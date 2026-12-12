<?php

namespace App\Domains\Stock;

use InvalidArgumentException;

/**
 * Stock quantities are numeric(14,4) in the database (ADR 0030). In PHP they are whole numbers of ten-thousandths,
 * so adding and comparing is exact; this class converts between the decimal text and that number.
 */
final class Quantity
{
    /** Ten-thousandths per unit. */
    public const int SCALE = 10000;

    /** The largest quantity a single movement or count may have (one million units). */
    public const int MAX = 1_000_000 * self::SCALE;

    /** Decimal text ("12", "-3.5", "0.0250") to ten-thousandths. */
    public static function parse(string|int|float $value): int
    {
        $text = trim((string) $value);
        if (preg_match('/^(-)?(\d{1,14})(?:[.,](\d{1,4})\d*)?$/', $text, $match) !== 1) {
            throw new InvalidArgumentException("Not a quantity: {$text}");
        }
        $units = (int) $match[2] * self::SCALE + (int) str_pad($match[3] ?? '', 4, '0');

        return ($match[1] ?? '') === '-' ? -$units : $units;
    }

    /** Ten-thousandths to decimal text without trailing zeros ("12", "-3.5"). */
    public static function format(int $units): string
    {
        $sign = $units < 0 ? '-' : '';
        $absolute = abs($units);
        $whole = intdiv($absolute, self::SCALE);
        $fraction = rtrim(str_pad((string) ($absolute % self::SCALE), 4, '0', STR_PAD_LEFT), '0');

        return $sign.$whole.($fraction === '' ? '' : '.'.$fraction);
    }

    /** Ten-thousandths as decimal text with four decimals, for the database. */
    public static function forDatabase(int $units): string
    {
        $sign = $units < 0 ? '-' : '';
        $absolute = abs($units);

        return $sign.intdiv($absolute, self::SCALE).'.'.str_pad((string) ($absolute % self::SCALE), 4, '0', STR_PAD_LEFT);
    }

    /** A database value (string, number or null) to ten-thousandths; null stays null. */
    public static function fromDatabase(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }
        if (is_int($value) || is_float($value) || is_string($value)) {
            return self::parse($value);
        }
        throw new InvalidArgumentException('Not a quantity.');
    }

    /** Value in cents of a quantity at a price per unit, rounded half away from zero. */
    public static function valueCents(int $units, int $unitCostCents): int
    {
        return (int) round($units * $unitCostCents / self::SCALE);
    }
}
