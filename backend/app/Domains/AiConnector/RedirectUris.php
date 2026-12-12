<?php

namespace App\Domains\AiConnector;

/**
 * Which return addresses (redirect_uri) an AI app may use: https to a known AI app, or the user's own computer
 * (loopback, any port, RFC 8252). An authorization code is never sent anywhere else.
 */
final class RedirectUris
{
    /** @var array<string, string> */
    private const array KNOWN_APPS = ['claude.ai' => 'Claude', 'claude.com' => 'Claude', 'chatgpt.com' => 'ChatGPT', 'chat.openai.com' => 'ChatGPT'];

    private const array LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '[::1]'];

    public const int MAX_LENGTH = 300;

    public static function allowed(string $uri): bool
    {
        if ($uri === '' || strlen($uri) > self::MAX_LENGTH || str_contains($uri, '#') || preg_match('/[\x00-\x20\x7F]/', $uri) === 1) {
            return false;
        }
        $parts = parse_url($uri);
        if (! is_array($parts) || isset($parts['user']) || isset($parts['pass']) || ! isset($parts['scheme'], $parts['host'])) {
            return false;
        }
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);

        if ($scheme === 'https' && isset(self::KNOWN_APPS[$host]) && ! isset($parts['port'])) {
            return true;
        }

        return in_array($scheme, ['http', 'https'], true) && in_array($host, self::LOOPBACK_HOSTS, true);
    }

    /** Host (and port) of an address, for showing where a connection returns to. */
    public static function host(string $uri): string
    {
        $parts = parse_url($uri);
        if (! is_array($parts) || ! isset($parts['host'])) {
            return '';
        }

        return strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /**
     * The name the consent screen shows: for a known host that name, never what the app says about itself.
     */
    public static function appLabel(string $uri, string $clientName): string
    {
        $host = strtolower((string) parse_url($uri, PHP_URL_HOST));
        if (isset(self::KNOWN_APPS[$host])) {
            return self::KNOWN_APPS[$host];
        }

        return 'Programma op je eigen computer'.($clientName !== '' ? " ({$clientName})" : '');
    }

    /**
     * The return address with the outcome (code or error), the state and the issuer (RFC 9207).
     *
     * @param  array<string, string>  $params
     */
    public static function withParams(string $uri, array $params): string
    {
        $params = array_filter([...$params, 'iss' => Endpoints::origin()], static fn (string $value): bool => $value !== '');

        return $uri.(str_contains($uri, '?') ? '&' : '?').http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }
}
