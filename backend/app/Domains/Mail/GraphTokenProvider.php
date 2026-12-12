<?php

namespace App\Domains\Mail;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Fetches an app-only access token for Microsoft Graph (OAuth 2.0 client credentials).
 *
 * The token is kept in memory only, never in the cache table: it lives as long as the queue worker
 * process and is refreshed a minute before it expires.
 */
final class GraphTokenProvider
{
    private ?string $token = null;

    private int $expiresAt = 0;

    public function __construct(
        private readonly string $tenantId,
        private readonly string $clientId,
        #[\SensitiveParameter] private readonly string $clientSecret,
    ) {}

    /** Drops the cached token, e.g. after Graph rejected it (revoked or rotated secret). */
    public function forget(): void
    {
        $this->token = null;
        $this->expiresAt = 0;
    }

    public function token(): string
    {
        if ($this->token !== null && time() < $this->expiresAt) {
            return $this->token;
        }

        if ($this->tenantId === '' || $this->clientId === '' || $this->clientSecret === '') {
            throw new RuntimeException('Microsoft Graph is not configured (GRAPH_TENANT_ID, GRAPH_CLIENT_ID, GRAPH_CLIENT_SECRET).');
        }

        $response = Http::asForm()
            ->timeout(15)
            ->post('https://login.microsoftonline.com/'.rawurlencode($this->tenantId).'/oauth2/v2.0/token', [
                'grant_type' => 'client_credentials',
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'scope' => 'https://graph.microsoft.com/.default',
            ]);

        // The error body can echo request details; only the status goes into the exception.
        if (! $response->successful()) {
            throw new RuntimeException('Microsoft Graph token request failed with HTTP '.$response->status().'.');
        }

        $token = $response->json('access_token');
        $expiresIn = $response->json('expires_in');
        if (! is_string($token) || $token === '' || ! is_numeric($expiresIn)) {
            throw new RuntimeException('Microsoft Graph token response is incomplete.');
        }

        $this->token = $token;
        $this->expiresAt = time() + max(0, (int) $expiresIn - 60);

        return $token;
    }
}
