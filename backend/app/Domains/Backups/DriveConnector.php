<?php

namespace App\Domains\Backups;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Connecting to and disconnecting from Google Drive (ADR 0115): OAuth 2 with the own Google app, offline access and
 * `prompt=consent` (else Google gives no refresh token a second time). The state is valid 15 minutes, for one use and
 * only for the user who started; the return page of the SPA hands code and state to the API.
 */
final class DriveConnector
{
    private const int STATE_MINUTES = 15;

    public function __construct(
        private readonly DriveClient $client,
        private readonly DriveSettings $settings,
    ) {}

    /**
     * The sign-in page of Google to send the browser to.
     *
     * @throws DriveError
     */
    public function authorizeUrl(User $user): string
    {
        if (! $this->settings->configured()) {
            throw new DriveError('not_configured', 'Vul eerst de Google-gegevens in (client ID en secret) en zorg voor een redirect URI (eigen adres of het openbare adres van de app in Beheer > Instellingen).', 409);
        }
        $state = bin2hex(random_bytes(24));
        Cache::put($this->stateKey($state), ['user' => $user->id], CarbonImmutable::now()->addMinutes(self::STATE_MINUTES));

        return DriveClient::AUTHORIZE.'?'.http_build_query([
            'client_id' => $this->settings->config()['client_id'], 'redirect_uri' => $this->settings->redirectUri(), 'response_type' => 'code',
            'scope' => DriveClient::SCOPE, 'access_type' => 'offline', 'prompt' => 'consent', 'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Back from Google with a code: fetch and keep the tokens, find or make the folder.
     *
     * @throws DriveError
     */
    public function finish(string $state, string $code, User $user): void
    {
        $pending = preg_match('/^[0-9a-f]{48}$/', $state) === 1 ? Cache::pull($this->stateKey($state)) : null;
        if (! is_array($pending) || ($pending['user'] ?? null) !== $user->id) {
            $this->settings->record(false, 'verbinden', 'Verbinden mislukt: de aanmelding is verlopen of hoort niet bij deze sessie', 'handmatig');

            throw new DriveError('invalid_state', 'Deze aanmelding is verlopen of hoort niet bij jouw sessie. Probeer opnieuw te verbinden.', 400);
        }
        if ($code === '' || strlen($code) > 2000) {
            throw new DriveError('invalid_code', 'Google gaf geen toestemmingscode terug.', 400);
        }
        try {
            $granted = $this->client->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $this->settings->redirectUri()]);
            if ($granted['refresh_token'] === '') {
                throw new DriveError('no_refresh_token', 'Google gaf geen blijvende toestemming. Trek de toegang van deze app in je Google-account in en verbind opnieuw.');
            }
        } catch (DriveError $error) {
            $this->settings->record(false, 'verbinden', 'Verbinden mislukt: '.$error->getMessage(), 'handmatig');

            throw $error;
        }
        $this->settings->setRefreshToken($granted['refresh_token']);
        $this->client->rememberAccess($granted['access_token'], $granted['expires_in']);
        $this->settings->saveState([
            'needs_reconnect' => false, 'redirect_changed' => false, 'folder_id' => '', 'folder_name' => '',
            'connected_at' => CarbonImmutable::now()->toIso8601String(), 'connected_by' => $user->name,
        ]);
        $account = $this->client->account();
        $this->settings->saveState(['account' => $account]);
        $this->client->ensureFolder();
        $this->settings->record(true, 'verbinden', 'Verbonden met Google Drive'.($account !== '' ? " ({$account})" : ''), 'handmatig');
    }

    /** Breaks the connection; true when Google withdrew the permission as well. */
    public function disconnect(): bool
    {
        // Let a running round end first, so it does not write state of the old account back afterwards.
        $lock = Cache::lock(DriveBackup::LOCK, 1800);
        try {
            $lock->block(30);
        } catch (LockTimeoutException) {
            $lock = null;
        }
        try {
            $refresh = $this->settings->refreshToken();
            $revoked = $refresh !== '' && $this->client->revoke($refresh);
            $this->client->forgetAccess();
            $this->settings->setRefreshToken('');
            $this->settings->saveState(['needs_reconnect' => false, 'folder_id' => '', 'folder_name' => '', 'account' => '', 'uploaded' => [], 'connected_at' => '', 'connected_by' => '']);
        } finally {
            $lock?->release();
        }
        $this->settings->record(true, 'verbreken', $revoked
            ? 'Verbinding verbroken en toestemming bij Google ingetrokken'
            : 'Verbinding verbroken (de toestemming bij Google kon niet worden ingetrokken: doe dat zelf in je Google-account)', 'handmatig');

        return $revoked;
    }

    private function stateKey(string $state): string
    {
        return 'backups:drive-state:'.$state;
    }
}
