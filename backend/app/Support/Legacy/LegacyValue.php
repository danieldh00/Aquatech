<?php

namespace App\Support\Legacy;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Turns values read from the old database (typed as mixed) into the types of this database: text with a length limit,
 * whole cents from euros, quantities with four decimals, moments and flags. Used by the import commands only.
 */
final class LegacyValue
{
    /** Plain text, trimmed and cut to the length; an empty result is an empty string. */
    public static function text(mixed $value, int $length): string
    {
        return trim(mb_substr(str_replace("\r", '', is_scalar($value) ? (string) $value : ''), 0, $length));
    }

    /** A whole number; anything else is 0. */
    public static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /** An id as text (uuid columns come back as strings); anything else is an empty string. */
    public static function id(mixed $value): string
    {
        return is_scalar($value) ? strtolower((string) $value) : '';
    }

    /** Whole cents from an amount in euros; empty for a missing or negative amount. */
    public static function cents(mixed $value): ?int
    {
        if (! is_numeric($value) || (float) $value < 0) {
            return null;
        }

        return min(100_000_000_00, (int) round((float) $value * 100));
    }

    /** A quantity as decimal text with four decimals (the format of numeric(14,4)). */
    public static function quantity(mixed $value): string
    {
        return number_format(is_numeric($value) ? (float) $value : 0.0, 4, '.', '');
    }

    /** A percentage between 0 and 100 with two decimals, or empty. */
    public static function percentage(mixed $value): ?string
    {
        if (! is_numeric($value) || (float) $value < 0 || (float) $value > 100) {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }

    /** A moment from text or a date object; empty when it cannot be read. */
    public static function moment(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /** A calendar day (YYYY-MM-DD) or empty. */
    public static function day(mixed $value): ?string
    {
        $moment = self::moment($value);

        return $moment?->format('Y-m-d');
    }

    /** A flag from true/1/'t'/'1'. */
    public static function flag(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 't' || $value === 'true';
    }
}
