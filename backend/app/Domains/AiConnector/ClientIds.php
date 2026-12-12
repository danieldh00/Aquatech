<?php

namespace App\Domains\AiConnector;

/**
 * The client_id of an AI app after dynamic registration (RFC 7591): its name and return addresses, signed with the
 * application key. So registration needs no table, and an id from elsewhere is refused.
 */
final class ClientIds
{
    private const string PREFIX = 'aqtc_';

    private const string FORMAT = '/^aqtc_([A-Za-z0-9_-]{10,2000})\\.([A-Za-z0-9_-]{43})$/';

    /**
     * Every registration gets its own id (random part), also for the same name and addresses in the same second:
     * a code or token of one registration never works for another.
     *
     * @param  list<string>  $redirectUris
     */
    public static function sign(string $name, array $redirectUris): string
    {
        $payload = Tokens::base64url((string) json_encode(['n' => $name, 'r' => $redirectUris, 't' => time(), 'i' => Tokens::base64url(random_bytes(12))], JSON_UNESCAPED_SLASHES));

        return self::PREFIX.$payload.'.'.self::signature($payload);
    }

    public static function verify(string $clientId): ?Client
    {
        if (preg_match(self::FORMAT, $clientId, $match) !== 1 || ! hash_equals(self::signature($match[1]), $match[2])) {
            return null;
        }

        return self::read($clientId, $match[1]);
    }

    /**
     * A client_id in the right form whose signature is not checked: the old application signed it with its own secret.
     * Only for a consent taken over from the old application, which also has to match its hash (ADR 0065).
     */
    public static function unsigned(string $clientId): ?Client
    {
        return preg_match(self::FORMAT, $clientId, $match) === 1 ? self::read($clientId, $match[1]) : null;
    }

    private static function read(string $clientId, string $payload): ?Client
    {
        $data = json_decode(Tokens::fromBase64url($payload), true);
        if (! is_array($data) || ! is_array($data['r'] ?? null)) {
            return null;
        }
        $uris = array_values(array_filter($data['r'], is_string(...)));
        $name = is_string($data['n'] ?? null) ? $data['n'] : '';

        return new Client(hash('sha256', $clientId), $name, $uris);
    }

    private static function signature(string $payload): string
    {
        return Tokens::base64url(hash_hmac('sha256', 'oauth-client:'.$payload, config()->string('app.key'), true));
    }
}
