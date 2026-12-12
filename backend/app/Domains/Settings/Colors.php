<?php

namespace App\Domains\Settings;

/**
 * Colour helpers for the theme and the document layout: parsing #rgb/#rrggbb and the WCAG 2.1 contrast ratio.
 */
final class Colors
{
    public const string WHITE = '#ffffff';

    /** The colour as lower-case #rrggbb, or null when it is no colour. Accepts #rgb and a missing #. */
    public static function hex(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^#?([0-9a-f]{3}|[0-9a-f]{6})$/i', trim($value), $match) !== 1) {
            return null;
        }
        $digits = strtolower($match[1]);
        if (strlen($digits) === 3) {
            $digits = $digits[0].$digits[0].$digits[1].$digits[1].$digits[2].$digits[2];
        }

        return '#'.$digits;
    }

    /** Contrast ratio between two #rrggbb colours, from 1 to 21. */
    public static function contrast(string $first, string $second): float
    {
        $light = max(self::luminance($first), self::luminance($second));
        $dark = min(self::luminance($first), self::luminance($second));

        return ($light + 0.05) / ($dark + 0.05);
    }

    /** Relative luminance (WCAG 2.1) of a #rrggbb colour. */
    private static function luminance(string $color): float
    {
        $channels = [];
        foreach ([1, 3, 5] as $offset) {
            $channel = hexdec(substr($color, $offset, 2)) / 255;
            $channels[] = $channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
