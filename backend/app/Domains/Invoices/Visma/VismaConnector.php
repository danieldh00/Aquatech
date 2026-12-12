<?php

namespace App\Domains\Invoices\Visma;

use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Connecting to and disconnecting from Visma (ADR 0051): OAuth 2 with the own app registration of the organisation.
 * The state is valid 15 minutes, for one use, and only for the user who started; the return page of the SPA hands
 * code and state to the API. Disconnecting first withdraws the refresh token at Visma (best effort) and then wipes
 * the tokens and the details of the connection here.
 */
final class VismaConnector
{
    private const int STATE_MINUTES = 15;

    public function __construct(
        private readonly VismaClient $client,
        private readonly VismaSettings $settings,
        private readonly VismaLogbook $log,
        private readonly Tenancy $tenancy,
    ) {}

    /** The sign-in page of Visma to send the browser to. */
    public function authorizeUrl(User $user): string
    {
        if (! $this->settings->configured()) {
            throw new VismaError('not_configured', 'Vul eerst de app-gegevens van Visma in.', 409);
        }
        $redirect = $this->settings->redirectUri();
        if ($redirect === '') {
            throw new VismaError('not_configured', 'Er is geen redirect URI: vul hem in bij de app-gegevens of vul het openbare adres van de app in (Beheer > Instellingen).', 409);
        }
        $state = bin2hex(random_bytes(24));
        Cache::put($this->stateKey($state), ['user' => $user->id], CarbonImmutable::now()->addMinutes(self::STATE_MINUTES));

        return $this->client->hosts()['identity'].'/connect/authorize?'.http_build_query([
            'client_id' => $this->settings->app()['client_id'], 'redirect_uri' => $redirect, 'scope' => VismaClient::SCOPES,
            'state' => $state, 'response_type' => 'code', 'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** Back from Visma with a code: fetch and keep the tokens, remember the name of the administration. */
    public function finish(string $state, string $code, User $user): string
    {
        $origin = ['source' => 'handmatig', 'actor' => $user->name];
        $pending = preg_match('/^[0-9a-f]{48}$/', $state) === 1 ? Cache::pull($this->stateKey($state)) : null;
        if (! is_array($pending) || ($pending['user'] ?? null) !== $user->id) {
            $this->log->record('aanmelding', false, 'Verbinden mislukt: de aanmelding is verlopen of hoort niet bij deze sessie', '', '', $origin);
            throw new VismaError('invalid_state', 'Deze aanmelding is verlopen of hoort niet bij jouw sessie. Probeer opnieuw te verbinden.', 400);
        }
        if ($code === '' || strlen($code) > 2000) {
            throw new VismaError('invalid_code', 'Visma gaf geen geldige code terug.', 400);
        }
        try {
            $granted = $this->client->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $this->settings->redirectUri()]);
            if ($granted['refresh_token'] === '') {
                throw new VismaError('token_failed', 'Visma gaf geen refresh token (toestemming offline_access ontbreekt).');
            }
        } catch (VismaError $error) {
            $this->log->record('aanmelding', false, 'Verbinden mislukt: '.$error->getMessage(), '', '', $origin);
            throw $error;
        }
        $this->client->rememberAccess($granted['access_token'], $granted['expires_in']);
        $this->settings->setRefreshToken($granted['refresh_token']);
        $company = '';
        try {
            $name = $this->client->api('GET', '/companysettings')['Name'] ?? '';
            $company = is_string($name) ? mb_substr(trim($name), 0, 200) : '';
        } catch (VismaError) {
            // The name is not needed.
        }
        $this->settings->save([
            'company_name' => $company, 'environment' => $this->settings->app()['environment'], 'connected_at' => CarbonImmutable::now()->toIso8601String(),
            'connected_by' => $user->name, 'scopes' => $granted['scope'] !== '' ? $granted['scope'] : VismaClient::SCOPES,
        ]);
        $this->log->record('verbonden', true, 'Verbonden met '.($company !== '' ? $company : 'de Visma-administratie'), 'van', '', $origin);

        return $company;
    }

    /** Breaks the connection; true when Visma withdrew the token as well. */
    public function disconnect(User $user): bool
    {
        $this->client->markDisconnecting(true);
        $revoked = false;
        // Let a running round end first: with the mark on it stops at its next call to Visma.
        $lock = Cache::lock('visma-run:'.$this->tenancy->id(), 600);
        try {
            $lock->block(30);
        } catch (LockTimeoutException) {
            $lock = null;
        }
        try {
            $refresh = $this->settings->refreshToken();
            if ($refresh !== '' && $this->settings->configured()) {
                $revoked = $this->client->revoke($refresh);
            }
            $this->client->forgetAccess();
            $this->settings->setRefreshToken('');
            $this->settings->save(['company_name' => '', 'connected_at' => '', 'connected_by' => '', 'environment' => '', 'scopes' => '']);
        } finally {
            $this->client->markDisconnecting(false);
            $lock?->release();
        }
        $this->log->record('verbroken', $revoked, $revoked
            ? 'Verbinding verbroken; de toegang is ook bij Visma ingetrokken'
            : 'Verbroken in AquaTech, maar intrekken bij Visma lukte niet: trek de toegang zo nodig zelf in bij Visma (gekoppelde apps)', '', '', ['source' => 'handmatig', 'actor' => $user->name]);

        return $revoked;
    }

    private function stateKey(string $state): string
    {
        return 'visma:state:'.$this->tenancy->id().':'.$state;
    }
}
