<?php

namespace App\Domains\Mail;

use Illuminate\Support\Facades\Cache;

/**
 * Keeps a drawn mail preview for a few minutes, per user and token, for the preview page of Beheer > Mail-opmaak.
 * The HTML is stored as base64: a preview with "€" or "×" in it must not depend on how the cache table stores
 * non-ASCII text (a text with those characters showed a server error on the preview page).
 */
final class MailPreviewStore
{
    private const int SECONDS = 300;

    public static function put(string $userId, string $token, string $html): void
    {
        Cache::put(self::key($userId, $token), base64_encode($html), self::SECONDS);
    }

    /** The stored HTML, or null when it is gone or expired. */
    public static function get(string $userId, string $token): ?string
    {
        $stored = Cache::get(self::key($userId, $token));
        $html = is_string($stored) ? base64_decode($stored, true) : false;

        return $html === false ? null : $html;
    }

    private static function key(string $userId, string $token): string
    {
        return 'mail-layout-preview:'.$userId.':'.preg_replace('/[^A-Za-z0-9]/', '', $token);
    }
}
