<?php

namespace App\Domains\Webshop\Storefront\Models;

/**
 * JavaScript-style value helpers for the catalogue feed (Number, String, truthiness, Object.values) shared by the catalogue builder.
 */
trait FeedValues
{
    /** Euros from cents, two decimals (euros in api-storefront-data.js). */
    private static function euros(mixed $cents): int|float
    {
        return self::whole(self::jsRound(self::number($cents)) / 100);
    }

    /** Math.round: halves go up (also for negative numbers). */
    private static function jsRound(float|int $value): float
    {
        return floor($value + 0.5);
    }

    /** A whole float as an int, so the JSON shows 12 like JavaScript does and not 12.0. */
    private static function whole(float|int $value): int|float
    {
        return is_float($value) && floor($value) === $value && abs($value) < PHP_INT_MAX ? (int) $value : $value;
    }

    /** Number(value) || 0 for the values of the feed. */
    private static function number(mixed $value): int|float
    {
        if (is_int($value) || is_float($value)) {
            return is_nan((float) $value) ? 0 : $value;
        }
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (is_string($value) && is_numeric(trim($value))) {
            return trim($value) + 0;
        }

        return 0;
    }

    /** Truthiness as in JavaScript for the values of the feed. */
    private static function truthy(mixed $value): bool
    {
        return ! ($value === null || $value === false || $value === '' || $value === 0 || $value === 0.0 || (is_float($value) && is_nan($value)));
    }

    /** String(value) for the values of the feed. */
    private static function text(mixed $value): string
    {
        return self::jsString($value);
    }

    /** String(value) as JavaScript writes it (true/false, whole numbers without decimals, null as "null"). */
    private static function jsString(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            $value === null => 'null',
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value) => (string) $value,
            is_float($value) => floor($value) === $value && abs($value) < 1e15 ? (string) (int) $value : (string) $value,
            is_array($value) => implode(',', array_map(self::jsString(...), $value)),
            default => '',
        };
    }

    /** String.trim: removes white space and line ends at both ends. */
    private static function jsTrim(string $text): string
    {
        return (string) preg_replace('/^[\s\x{feff}\x{a0}]+|[\s\x{feff}\x{a0}]+$/u', '', $text);
    }

    /**
     * The values of an object in their order (Object.values); anything else has none.
     *
     * @return list<mixed>
     */
    private static function valuesOf(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }

    /**
     * A key-value map from the feed: an array as is, an object (the feed's own `(object)` cast) as an array, anything else empty.
     *
     * @return array<mixed>
     */
    private static function mapOf(mixed $value): array
    {
        if (is_object($value)) {
            return get_object_vars($value);
        }

        return is_array($value) ? $value : [];
    }

    /** The values of a list from the feed joined with spaces, as JavaScript's join(' '); anything else is empty. */
    private static function join(mixed $value): string
    {
        // Array.prototype.join(' '): null and undefined become empty, everything else as String() writes it.
        return is_array($value) ? implode(' ', array_map(static fn (mixed $item): string => $item === null ? '' : self::jsString($item), $value)) : '';
    }

    /**
     * A list from the feed: its objects (anything else counts as empty).
     *
     * @return list<array<mixed>>
     */
    private static function listOf(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }
}
