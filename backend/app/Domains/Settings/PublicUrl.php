<?php

namespace App\Domains\Settings;

/**
 * Checks and normalises a public address of the app: https (http only for localhost), no user or password,
 * at most 200 characters; the result is origin plus path with a trailing slash.
 */
final class PublicUrl
{
    public const int MAX = 200;

    /** The normalised address, or null when the input is not a usable address. */
    public static function normalise(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '' || mb_strlen($raw) > self::MAX || preg_match('/\s/u', $raw) === 1) {
            return null;
        }
        $parts = parse_url($raw);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $local = in_array($host, ['localhost', '127.0.0.1'], true);
        if ($scheme !== 'https' && ! ($scheme === 'http' && $local)) {
            return null;
        }
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '/';
        if (! str_ends_with($path, '/')) {
            $path .= '/';
        }

        return "{$scheme}://{$host}{$port}{$path}";
    }
}
