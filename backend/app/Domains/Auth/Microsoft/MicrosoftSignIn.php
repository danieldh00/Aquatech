<?php

namespace App\Domains\Auth\Microsoft;

use App\Domains\Mail\MailPatterns;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * OpenID Connect with Microsoft Entra ID (ADR 0182): authorization code flow with PKCE and a client secret, on the
 * endpoints of the one allowed tenant.
 *
 * The signature of the ID token is not checked on purpose: the token never passes the browser, it comes straight from
 * Microsoft's token endpoint over TLS in answer to our client secret (OpenID Connect Core, 3.1.3.7, item 6). Every claim is
 * checked.
 */
final class MicrosoftSignIn
{
    private const string HOST = 'https://login.microsoftonline.com/';

    private const string SCOPE = 'openid profile';

    /** Clock difference with Microsoft that is still accepted, in seconds. */
    private const int LEEWAY = 60;

    /**
     * The address at Microsoft the browser goes to.
     *
     * @param  bool  $choose  always show the list of accounts, also when one is signed in at Microsoft
     */
    public function address(MicrosoftLogin $login, PendingSignIn $pending, bool $choose): string
    {
        return $this->endpoint($login, 'authorize').'?'.http_build_query([
            'client_id' => $login->clientId,
            'response_type' => 'code',
            'response_mode' => 'query',
            'redirect_uri' => MicrosoftLogin::redirectUri(),
            'scope' => self::SCOPE,
            'state' => $pending->state,
            'nonce' => $pending->nonce,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $pending->verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ] + ($choose ? ['prompt' => 'select_account'] : []), '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Trades the one-time code for the identity of the person who signed in.
     *
     * @throws MicrosoftSignInError When Microsoft refuses, or the answer is not for this app, tenant and sign-in.
     */
    public function identity(MicrosoftLogin $login, PendingSignIn $pending, #[\SensitiveParameter] string $code): MicrosoftIdentity
    {
        try {
            $response = Http::asForm()->acceptJson()->timeout(15)->withoutRedirecting()->post($this->endpoint($login, 'token'), [
                'grant_type' => 'authorization_code',
                'client_id' => $login->clientId,
                'client_secret' => $login->clientSecret,
                'code' => $code,
                'redirect_uri' => MicrosoftLogin::redirectUri(),
                'code_verifier' => $pending->verifier,
                'scope' => self::SCOPE,
            ]);
        } catch (ConnectionException) {
            throw new MicrosoftSignInError('unreachable');
        }
        if ($response->status() !== 200) {
            $description = $response->json('error_description');
            $number = is_string($description) && preg_match('/AADSTS(\d{4,7})/', $description, $match) === 1 ? $match[1] : '';
            // Only the error number: the description can hold names and addresses.
            Log::warning('Microsoft refused the sign-in code.', ['status' => $response->status(), 'aadsts' => $number]);
            // 7000215 = wrong secret, 7000222 = expired secret: the person cannot solve that, an administrator can.
            throw new MicrosoftSignInError(in_array($number, ['7000215', '7000222'], true) ? 'secret_refused' : 'refused');
        }

        return $this->check($login, $pending, self::claims($response->json('id_token')));
    }

    /**
     * @param  array<array-key, mixed>  $claims
     */
    private function check(MicrosoftLogin $login, PendingSignIn $pending, array $claims): MicrosoftIdentity
    {
        $tenant = self::lower($claims, 'tid');
        $object = self::lower($claims, 'oid');
        $now = now()->getTimestamp();
        $expires = $claims['exp'] ?? null;
        $from = $claims['nbf'] ?? $now;

        if ($tenant !== $login->tenantId || self::lower($claims, 'iss') !== self::HOST.$login->tenantId.'/v2.0') {
            throw new MicrosoftSignInError('other_tenant');
        }
        $valid = self::lower($claims, 'aud') === $login->clientId
            && hash_equals($pending->nonce, self::text($claims, 'nonce'))
            && is_int($expires) && $expires > $now - self::LEEWAY
            && is_int($from) && $from <= $now + self::LEEWAY
            && preg_match(MailPatterns::GUID, $object) === 1;
        if (! $valid) {
            throw new MicrosoftSignInError('invalid');
        }
        if (self::isGuest($claims, $tenant)) {
            throw new MicrosoftSignInError('guest');
        }
        $account = self::text($claims, 'preferred_username');

        return new MicrosoftIdentity($tenant, $object, mb_substr($account !== '' ? $account : self::text($claims, 'name'), 0, 255), array_values(array_filter((array) ($claims['amr'] ?? []), 'is_string')));
    }

    /**
     * A guest lives in another tenant and only visits this one: `acct` is 1 (optional claim), or the identity provider
     * is not this tenant.
     *
     * @param  array<array-key, mixed>  $claims
     */
    private static function isGuest(array $claims, string $tenant): bool
    {
        $provider = self::lower($claims, 'idp');

        return in_array($claims['acct'] ?? null, [1, '1'], true) || ($provider !== '' && ! str_contains($provider, $tenant));
    }

    private function endpoint(MicrosoftLogin $login, string $name): string
    {
        return self::HOST.rawurlencode($login->tenantId).'/oauth2/v2.0/'.$name;
    }

    /**
     * The payload of the ID token.
     *
     * @return array<array-key, mixed>
     */
    private static function claims(#[\SensitiveParameter] mixed $token): array
    {
        $parts = is_string($token) ? explode('.', $token) : [];
        if (count($parts) !== 3) {
            throw new MicrosoftSignInError('invalid');
        }
        try {
            $claims = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), true), true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new MicrosoftSignInError('invalid');
        }

        return is_array($claims) ? $claims : throw new MicrosoftSignInError('invalid');
    }

    /** @param  array<array-key, mixed>  $claims */
    private static function text(array $claims, string $key): string
    {
        return is_string($claims[$key] ?? null) ? $claims[$key] : '';
    }

    /** @param  array<array-key, mixed>  $claims */
    private static function lower(array $claims, string $key): string
    {
        return mb_strtolower(self::text($claims, $key));
    }
}
