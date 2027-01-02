<?php

namespace App\Domains\Inquiries;

/** Cleans what a visitor typed, so that it can always be kept: a strange character never costs us the aanvraag. */
final class VisitorText
{
    /** On one line, at most `$max` characters. */
    public static function line(string $typed, int $max): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', self::text($typed))), 0, $max);
    }

    /** Without broken characters, which would empty the whole field, and without control characters, which PostgreSQL or a screen cannot hold; line breaks stay. */
    public static function text(string $typed): string
    {
        $text = (string) preg_replace('/\r\n?/', "\n", mb_scrub($typed, 'UTF-8'));

        return trim((string) preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]/u', ' ', $text));
    }
}
