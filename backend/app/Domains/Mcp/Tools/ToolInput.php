<?php

namespace App\Domains\Mcp\Tools;

use Illuminate\Support\Str;

/** Reading the input of the AI: short, clean text and bounded numbers, never trusted as is. */
final class ToolInput
{
    /** Text without control characters, trimmed and at most `$max` characters. */
    public static function text(mixed $value, int $max): string
    {
        if (! is_scalar($value)) {
            return '';
        }

        return mb_substr(trim((string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', (string) $value)), 0, $max);
    }

    /** A whole number between the bounds, otherwise the default. */
    public static function int(mixed $value, int $min, int $max, int $default): int
    {
        $number = is_int($value) ? $value : (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1 ? (int) trim($value) : (is_float($value) ? (int) $value : null));

        return $number === null ? $default : max($min, min($max, $number));
    }

    /** Lower case without accents, to compare names and codes. */
    public static function fold(string $text): string
    {
        return mb_strtolower(Str::ascii($text));
    }

    /** Cents as euros with two decimals (as the AI apps know the amounts). */
    public static function euros(?int $cents): ?float
    {
        return $cents === null ? null : round($cents / 100, 2);
    }
}
