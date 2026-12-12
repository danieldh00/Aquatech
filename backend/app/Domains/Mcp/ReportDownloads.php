<?php

namespace App\Domains\Mcp;

use Illuminate\Support\Facades\Cache;

/**
 * Excel reports of the AI connection wait here until the user fetches them. The AI app only gets text back, so it
 * passes on a link; the file belongs to one user, waits 15 minutes and only the SHA-256 of the token is the key.
 * Stored in the cache (database), so every app process sees it; nothing lands on disk.
 */
final class ReportDownloads
{
    public const int TTL_SECONDS = 15 * 60;

    /** Largest report that is kept (bytes). */
    public const int MAX_BYTES = 5 * 1024 * 1024;

    public const string XLSX_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /**
     * Keeps a report for this user. Null when the file is too large.
     *
     * @return array{token: string, fileName: string, expiresAt: int}|null
     */
    public function put(string $userId, string $fileName, string $content): ?array
    {
        if (strlen($content) > self::MAX_BYTES) {
            return null;
        }
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $name = self::safeFileName($fileName);
        Cache::put(self::key($token), ['user' => $userId, 'name' => $name, 'body' => base64_encode($content)], self::TTL_SECONDS);

        return ['token' => $token, 'fileName' => $name, 'expiresAt' => time() + self::TTL_SECONDS];
    }

    /**
     * The report behind a token, only for the user who made it.
     *
     * @return array{fileName: string, content: string}|null
     */
    public function get(string $userId, string $token): ?array
    {
        $entry = Cache::get(self::key($token));
        if (! is_array($entry) || ! is_string($entry['user'] ?? null) || ! hash_equals($entry['user'], $userId)
            || ! is_string($entry['name'] ?? null) || ! is_string($entry['body'] ?? null)) {
            return null;
        }
        $content = base64_decode($entry['body'], true);

        return $content === false ? null : ['fileName' => $entry['name'], 'content' => $content];
    }

    /** Letters, digits and - _ . only, always ending in .xlsx. */
    public static function safeFileName(string $name): string
    {
        $base = (string) preg_replace('/\.xlsx$/i', '', $name);
        $base = (string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $base);
        $base = substr(ltrim($base, '._'), 0, 80);

        return ($base === '' ? 'rapport' : $base).'.xlsx';
    }

    private static function key(string $token): string
    {
        return 'mcp-rapport:'.hash('sha256', $token);
    }
}
