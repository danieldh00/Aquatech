<?php

namespace App\Domains\AiConnector;

/**
 * Codes and tokens of the AI connection: `aqt_<kind>_<tenant>.<secret>`. Only their SHA-256 is stored. The tenant
 * in front lets every lookup filter on tenant_id (and use the index).
 */
final class Tokens
{
    public const string CODE = 'ac';

    public const string ACCESS = 'at';

    public const string REFRESH = 'rt';

    // The tenant part is a uuid: anything else never reaches the uuid column (PostgreSQL would answer 22P02, a 500).
    private const string FORMAT = '/^aqt_(ac|at|rt)_([0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})\.([A-Za-z0-9_-]{43})$/';

    public static function new(string $kind, string $tenantId): string
    {
        return "aqt_{$kind}_{$tenantId}.".self::base64url(random_bytes(32));
    }

    /**
     * The tenant and hash of a presented code or token, when its form and kind are right.
     *
     * @return array{tenant: string, hash: string}|null
     */
    public static function parse(string $value, string $kind): ?array
    {
        if (preg_match(self::FORMAT, $value, $match) !== 1 || $match[1] !== $kind) {
            return null;
        }

        return ['tenant' => $match[2], 'hash' => self::hash($value)];
    }

    public static function hash(string $value): string
    {
        return hash('sha256', $value);
    }

    /** PKCE with S256: the base64url SHA-256 of the verifier must be the challenge. */
    public static function pkceMatches(string $verifier, string $challenge): bool
    {
        if (preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier) !== 1) {
            return false;
        }

        return hash_equals($challenge, self::base64url(hash('sha256', $verifier, true)));
    }

    public static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function fromBase64url(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), true);
    }
}
