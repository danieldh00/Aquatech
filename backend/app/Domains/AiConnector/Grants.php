<?php

namespace App\Domains\AiConnector;

use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Storage of the consents of the AI connection: codes, token exchange with PKCE, refresh with rotation, lookup of an
 * access token and revoking. A reused code or an old refresh token (after a short grace period) means something
 * leaked: the whole consent ends (RFC 9700, 4.14).
 */
final class Grants
{
    /** The AI app exchanges the code within seconds. */
    public const int CODE_TTL_SECONDS = 300;

    public const int ACCESS_TTL_SECONDS = 3600;

    /** A refresh token and the consent itself last 180 days after the last refresh (sliding). */
    public const int REFRESH_TTL_DAYS = 180;

    /**
     * A second refresh with the token that was just rotated (parallel request, retry after a network error) within this
     * time only gets invalid_grant; after it, reuse counts as misuse and the consent ends.
     */
    public const int REFRESH_GRACE_SECONDS = 60;

    /** The moment of last use is written at most this often (no write per request). */
    private const int TOUCH_EVERY_SECONDS = 300;

    /**
     * Records a new consent with a one-time authorization code (after "Toestaan" on the consent screen).
     *
     * @param  list<string>  $scopes
     */
    public function createCode(PendingRequest $request, string $userId, string $fingerprint, array $scopes): string
    {
        $code = Tokens::new(Tokens::CODE, app(Tenancy::class)->id());
        $grant = new OAuthGrant;
        $grant->forceFill([
            'user_id' => $userId,
            'client_id_hash' => $request->clientHash,
            'client_name' => mb_substr($request->appLabel(), 0, 100),
            'redirect_uri' => $request->redirectUri,
            'scopes' => $scopes,
            'resource' => $request->resource,
            'fingerprint' => $fingerprint,
            'code_hash' => Tokens::hash($code),
            'code_challenge' => $request->codeChallenge,
            'code_expires_at' => now()->addSeconds(self::CODE_TTL_SECONDS),
            'expires_at' => now()->addDays(self::REFRESH_TTL_DAYS),
        ]);
        $grant->save();

        return $code;
    }

    /**
     * Exchanges an authorization code for tokens. Checks the app, the return address, the resource and PKCE.
     */
    public function exchangeCode(string $code, Client $client, string $redirectUri, string $verifier, string $resource): IssuedTokens
    {
        $invalid = IssuedTokens::error('invalid_grant', 'De autorisatiecode is ongeldig of verlopen.');
        $parsed = Tokens::parse($code, Tokens::CODE);
        $grant = $parsed === null ? null : $this->find('code_hash', $parsed['hash']);
        if ($parsed === null || $grant === null || ! $grant->isAlive()) {
            return $invalid;
        }
        if ($grant->code_used_at !== null) {
            // The same code a second time: someone else has it too. Everything of this consent ends.
            $this->revoke($grant);

            return $invalid;
        }
        if ($grant->code_expires_at->isPast() || ! hash_equals($grant->client_id_hash, $client->hash) || $grant->redirect_uri !== $redirectUri) {
            return $invalid;
        }
        if ($resource !== '' && $resource !== $grant->resource) {
            return IssuedTokens::error('invalid_target', 'Dit token is voor een andere server aangevraagd.');
        }
        if (! Tokens::pkceMatches($verifier, $grant->code_challenge)) {
            return $invalid;
        }

        return $this->issue($grant, static fn (Builder $query) => $query->whereNull('code_used_at')->where('code_hash', $parsed['hash']), null) ?? $invalid;
    }

    /**
     * New tokens for a refresh token; the old one ends (rotation). `$signedClient` is false for a client_id that this
     * installation did not sign: that only works for a consent taken over from the old application (ADR 0065), whose
     * AI app keeps the client_id the old application gave it.
     */
    public function refresh(string $refreshToken, Client $client, string $resource, bool $signedClient = true): IssuedTokens
    {
        $invalid = IssuedTokens::error('invalid_grant', 'Het vernieuwingstoken is ongeldig of verlopen. Koppel de app opnieuw.');
        $parsed = Tokens::parse($refreshToken, Tokens::REFRESH);
        if ($parsed === null) {
            return $invalid;
        }
        $grant = $this->find('refresh_hash', $parsed['hash']);
        if ($grant === null) {
            $reused = $this->find('previous_refresh_hash', $parsed['hash']);
            if ($reused !== null && $reused->revoked_at === null
                && ($reused->rotated_at === null || $reused->rotated_at->diffInSeconds(now()) > self::REFRESH_GRACE_SECONDS)) {
                $this->revoke($reused);
            }

            return $invalid;
        }
        if (! $grant->isAlive() || $grant->refresh_expires_at === null || $grant->refresh_expires_at->isPast()
            || ! hash_equals($grant->client_id_hash, $client->hash) || (! $signedClient && $grant->imported_at === null)) {
            return $invalid;
        }
        if ($resource !== '' && $resource !== $grant->resource) {
            return IssuedTokens::error('invalid_target', 'Dit token is voor een andere server aangevraagd.');
        }

        return $this->issue($grant, static fn (Builder $query) => $query->where('refresh_hash', $parsed['hash']), $parsed['hash']) ?? $invalid;
    }

    /** The consent behind a valid access token, or null. */
    public function findAccess(string $accessToken): ?OAuthGrant
    {
        $parsed = Tokens::parse($accessToken, Tokens::ACCESS);
        $grant = $parsed === null ? null : $this->find('access_hash', $parsed['hash']);
        if ($grant === null || ! $grant->isAlive() || $grant->access_expires_at === null || $grant->access_expires_at->isPast()) {
            return null;
        }

        return $grant;
    }

    /** Records the moment of last use, at most once every five minutes. */
    public function touch(OAuthGrant $grant): void
    {
        if ($grant->last_used_at !== null && $grant->last_used_at->diffInSeconds(now()) < self::TOUCH_EVERY_SECONDS) {
            return;
        }
        OAuthGrant::query()->whereKey($grant->id)->update(['last_used_at' => now()]);
    }

    /** Ends a consent: all its tokens stop working at once. */
    public function revoke(OAuthGrant $grant): bool
    {
        return OAuthGrant::query()->whereKey($grant->id)->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'access_hash' => null, 'refresh_hash' => null, 'updated_at' => now()]) > 0;
    }

    /** Ends every consent of a user. */
    public function revokeAll(string $userId): void
    {
        OAuthGrant::query()->where('user_id', $userId)->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'access_hash' => null, 'refresh_hash' => null, 'updated_at' => now()]);
    }

    /** Revokes the consent of an access or refresh token of this app (RFC 7009); unknown tokens do nothing. */
    public function revokeByToken(string $token, Client $client, bool $signedClient = true): void
    {
        foreach ([Tokens::ACCESS => 'access_hash', Tokens::REFRESH => 'refresh_hash'] as $kind => $column) {
            $parsed = Tokens::parse($token, $kind);
            $grant = $parsed === null ? null : $this->find($column, $parsed['hash']);
            if ($grant !== null && hash_equals($grant->client_id_hash, $client->hash) && ($signedClient || $grant->imported_at !== null)) {
                $this->revoke($grant);

                return;
            }
        }
    }

    /**
     * The consent with this code or token hash. Always within the organisation of this installation: a consent taken
     * over from the old application has tokens that carry the old organisation id (ADR 0065), so the tenant in the
     * token only has to have the right form.
     */
    private function find(string $column, string $hash): ?OAuthGrant
    {
        return OAuthGrant::query()->select(OAuthGrant::COLUMNS)
            ->where('tenant_id', app(Tenancy::class)->id())->where($column, $hash)->first();
    }

    /**
     * Puts new tokens on a consent, only when the previous state still holds: of two parallel requests one wins.
     *
     * @param  callable(Builder<OAuthGrant>): Builder<OAuthGrant>  $condition
     */
    private function issue(OAuthGrant $grant, callable $condition, ?string $previousRefreshHash): ?IssuedTokens
    {
        $accessToken = Tokens::new(Tokens::ACCESS, $grant->tenant_id);
        $refreshToken = Tokens::new(Tokens::REFRESH, $grant->tenant_id);
        $now = CarbonImmutable::now();
        // The consent slides along with every refresh, so a connection in use does not expire.
        $expires = $now->addDays(self::REFRESH_TTL_DAYS)->max($grant->expires_at);
        $values = [
            'expires_at' => $expires,
            'access_hash' => Tokens::hash($accessToken),
            'access_expires_at' => $now->addSeconds(self::ACCESS_TTL_SECONDS),
            'refresh_hash' => Tokens::hash($refreshToken),
            'refresh_expires_at' => $now->addDays(self::REFRESH_TTL_DAYS)->min($expires),
            'rotated_at' => $now,
            'code_used_at' => $grant->code_used_at ?? $now,
            'last_used_at' => $now,
            'updated_at' => $now,
        ];
        if ($previousRefreshHash !== null) {
            $values['previous_refresh_hash'] = $previousRefreshHash;
        }

        $changed = $condition(OAuthGrant::query()->whereKey($grant->id)->whereNull('revoked_at'))->update($values);
        if ($changed !== 1) {
            return null;
        }

        return IssuedTokens::tokens($grant, $accessToken, $refreshToken, self::ACCESS_TTL_SECONDS);
    }
}
