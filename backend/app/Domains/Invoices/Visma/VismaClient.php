<?php

namespace App\Domains\Invoices\Visma;

use App\Support\Tenancy\Tenancy;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Talks to Visma eAccounting (ADR 0051): tokens with the own app registration of the organisation and calls to the
 * API. The hosts are fixed (never an address typed by a user, so no SSRF). The access token (60 minutes) is kept
 * encrypted in the cache; the refresh token lives in the settings. While the connection is being broken nothing new
 * starts and no token is renewed.
 */
final class VismaClient
{
    public const array HOSTS = [
        'production' => ['identity' => 'https://identity.vismaonline.com', 'api' => 'https://eaccountingapi.vismaonline.com/v2'],
        'sandbox' => ['identity' => 'https://identity-sandbox.test.vismaonline.com', 'api' => 'https://eaccountingapi-sandbox.test.vismaonline.com/v2'],
    ];

    public const string SCOPES = 'ea:api offline_access ea:sales';

    private const int TIMEOUT_SECONDS = 20;

    public function __construct(private readonly VismaSettings $settings, private readonly VismaLogbook $log, private readonly Tenancy $tenancy) {}

    /**
     * @return array{identity: string, api: string}
     */
    public function hosts(): array
    {
        return self::HOSTS[$this->settings->app()['environment']];
    }

    /**
     * Asks Visma for tokens with the app registration (authorization code or refresh token).
     *
     * @param  array<string, string>  $form
     * @return array{access_token: string, refresh_token: string, expires_in: int, scope: string}
     */
    public function tokenRequest(array $form): array
    {
        $app = $this->settings->app();
        try {
            $response = Http::asForm()->acceptJson()->timeout(self::TIMEOUT_SECONDS)->withoutRedirecting()
                ->withBasicAuth($app['client_id'], $this->settings->clientSecret())
                ->post($this->hosts()['identity'].'/connect/token', $form);
        } catch (ConnectionException $error) {
            throw new VismaError('unreachable', 'Visma is niet bereikbaar.', 502, $error);
        }
        $body = $response->json();
        $body = is_array($body) ? $body : [];
        $access = $body['access_token'] ?? null;
        if (! $response->successful() || ! is_string($access) || $access === '') {
            $grant = ($body['error'] ?? null) === 'invalid_grant';
            throw new VismaError(
                $grant ? 'reconnect' : 'token_failed',
                $grant ? 'De verbinding met Visma is verlopen of ingetrokken: verbind opnieuw.' : 'Visma weigert de aanmelding (controleer client ID, secret en redirect URI).',
                502,
                new \RuntimeException('Visma sign-in '.$response->status().': '.mb_substr(is_string($body['error'] ?? null) ? $body['error'] : '', 0, 80)),
            );
        }
        $refresh = $body['refresh_token'] ?? '';
        $expires = $body['expires_in'] ?? 3600;
        $scope = $body['scope'] ?? '';

        return [
            'access_token' => $access,
            'refresh_token' => is_string($refresh) ? $refresh : '',
            'expires_in' => is_numeric($expires) ? (int) $expires : 3600,
            'scope' => is_string($scope) ? $scope : '',
        ];
    }

    /** Keeps an access token (encrypted) until a minute before it ends. */
    public function rememberAccess(#[\SensitiveParameter] string $token, int $expiresIn): void
    {
        Cache::put($this->cacheKey(), Crypt::encryptString($token), max(60, $expiresIn - 60));
    }

    public function forgetAccess(): void
    {
        Cache::forget($this->cacheKey());
    }

    /** A valid access token: from the cache, or a new one with the refresh token. */
    public function accessToken(): string
    {
        if ($this->disconnecting()) {
            throw new VismaError('disconnecting', 'De verbinding met Visma wordt verbroken.', 409);
        }
        $cached = Cache::get($this->cacheKey());
        if (is_string($cached)) {
            try {
                return Crypt::decryptString($cached);
            } catch (\Throwable) {
                $this->forgetAccess();
            }
        }
        $refresh = $this->settings->refreshToken();
        if ($refresh === '') {
            throw new VismaError('not_connected', 'Deze omgeving is niet verbonden met Visma.', 409);
        }
        if (! $this->settings->configured()) {
            throw new VismaError('not_configured', 'Vul eerst de app-gegevens van Visma in (Beheer > Visma).', 409);
        }
        try {
            $granted = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $refresh]);
        } catch (VismaError $error) {
            $this->log->record('aanmelding', false, $error->getMessage());
            throw $error;
        }
        $this->rememberAccess($granted['access_token'], $granted['expires_in']);
        // Visma may hand out a new refresh token: keep the new one.
        if ($granted['refresh_token'] !== '' && $granted['refresh_token'] !== $refresh) {
            $this->settings->setRefreshToken($granted['refresh_token']);
        }

        return $granted['access_token'];
    }

    /**
     * One API call; after a 401 once more with a fresh access token.
     *
     * @param  array<string, mixed>|null  $body
     * @return array<array-key, mixed>
     */
    public function api(string $method, string $path, ?array $body = null, bool $retried = false): array
    {
        $token = $this->accessToken();
        try {
            $request = $this->request($token);
            $url = $this->hosts()['api'].$path;
            $response = $body === null ? $request->send($method, $url) : $request->send($method, $url, ['json' => $body]);
        } catch (ConnectionException $error) {
            throw new VismaError('unreachable', 'Visma is niet bereikbaar.', 502, $error);
        }
        if ($response->status() === 401 && ! $retried) {
            $this->forgetAccess();

            return $this->api($method, $path, $body, true);
        }
        $out = $response->json();
        $out = is_array($out) ? $out : [];
        if (! $response->successful()) {
            throw $this->failure($response, $out, $method, $path);
        }

        return $out;
    }

    /**
     * A list over pages of 200 (with or without `Data` in the answer).
     *
     * @return list<array<array-key, mixed>>
     */
    public function list(string $path, int $maxPages = 10): array
    {
        $all = [];
        for ($page = 1; $page <= $maxPages; $page++) {
            $out = $this->api('GET', $path.(str_contains($path, '?') ? '&' : '?').'$page='.$page.'&$pagesize=200');
            $items = self::items($out);
            array_push($all, ...$items);
            $meta = is_array($out['Meta'] ?? null) ? $out['Meta'] : [];
            $total = is_numeric($meta['TotalNumberOfPages'] ?? null) ? (int) $meta['TotalNumberOfPages'] : 1;
            if ($page >= $total || $items === []) {
                break;
            }
        }

        return $all;
    }

    /** Asks Visma to withdraw the refresh token; true when Visma confirmed it. */
    public function revoke(#[\SensitiveParameter] string $refresh): bool
    {
        $app = $this->settings->app();
        try {
            return Http::asForm()->timeout(self::TIMEOUT_SECONDS)->withoutRedirecting()
                ->withBasicAuth($app['client_id'], $this->settings->clientSecret())
                ->post($this->hosts()['identity'].'/connect/revocation', ['token' => $refresh, 'token_type_hint' => 'refresh_token'])
                ->successful();
        } catch (ConnectionException) {
            return false;
        }
    }

    /** Marks the connection as being broken (or not any more): no new calls start meanwhile. */
    public function markDisconnecting(bool $on): void
    {
        $on ? Cache::put($this->cacheKey('disconnecting'), true, 120) : Cache::forget($this->cacheKey('disconnecting'));
    }

    public function disconnecting(): bool
    {
        return Cache::get($this->cacheKey('disconnecting')) === true;
    }

    /**
     * The items of an answer of Visma: a plain list or the list under `Data`.
     *
     * @param  array<array-key, mixed>  $out
     * @return list<array<array-key, mixed>>
     */
    public static function items(array $out): array
    {
        $list = array_is_list($out) ? $out : (is_array($out['Data'] ?? null) ? $out['Data'] : []);

        return array_values(array_filter($list, is_array(...)));
    }

    private function request(#[\SensitiveParameter] string $token): PendingRequest
    {
        return Http::withToken($token)->acceptJson()->timeout(self::TIMEOUT_SECONDS)->withoutRedirecting();
    }

    /**
     * @param  array<array-key, mixed>  $out
     */
    private function failure(Response $response, array $out, string $method, string $path): VismaError
    {
        $message = $out['Message'] ?? $out['DeveloperErrorMessage'] ?? $out['message'] ?? null;
        $readable = is_string($message) && $message !== '' ? mb_substr($message, 0, 300) : 'status '.$response->status();

        return new VismaError(
            $response->status() === 403 ? 'forbidden' : 'api_error',
            'Visma: '.$readable,
            502,
            new \RuntimeException('Visma '.$method.' '.strtok($path, '?').' gave '.$response->status()),
        );
    }

    private function cacheKey(string $kind = 'access'): string
    {
        return 'visma:'.$kind.':'.$this->tenancy->id();
    }
}
