<?php

namespace App\Domains\Purchasing;

use InvalidArgumentException;

/**
 * Quantities in the base unit with at most four decimals (numeric(14,4), as in the old application), calculated as
 * whole numbers of 1/10000 so no float rounding creeps in. Amounts follow ADR 0009: half a cent goes away from zero.
 */
final class Quantity
{
    public const int SCALE = 10000;

    /** The quantity as a whole number of 1/10000 units, from a database string, input or integer. */
    public static function toUnits(string|int|float $value): int
    {
        if (is_int($value)) {
            return $value * self::SCALE;
        }
        $text = is_float($value) ? rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.') : trim($value);
        if (preg_match('/^(-?)(\d{1,12})(?:\.(\d{1,4})0*)?$/', $text, $parts) !== 1) {
            throw new InvalidArgumentException("Not a quantity: {$text}");
        }
        $units = (int) $parts[2] * self::SCALE + (int) str_pad($parts[3] ?? '', 4, '0');

        return $parts[1] === '-' ? -$units : $units;
    }

    /** The quantity as text without trailing zeros: 12.5, 3, 0.25. */
    public static function format(int $units): string
    {
        $sign = $units < 0 ? '-' : '';
        $units = abs($units);
        $whole = intdiv($units, self::SCALE);
        $fraction = rtrim(str_pad((string) ($units % self::SCALE), 4, '0', STR_PAD_LEFT), '0');

        return $sign.$whole.($fraction === '' ? '' : '.'.$fraction);
    }

    /** The amount in cents of a quantity at a price per unit, rounded half away from zero. */
    public static function amountCents(int $units, int $unitCostCents): int
    {
        $product = $units * $unitCostCents;
        $cents = intdiv(abs($product) + intdiv(self::SCALE, 2), self::SCALE);

        return $product < 0 ? -$cents : $cents;
    }

    /** Rounds up to a whole multiple of the pack size (in whole units). */
    public static function roundUpToPack(int $units, int $packSize): int
    {
        $pack = max(1, $packSize) * self::SCALE;

        return $units <= 0 ? 0 : intdiv($units + $pack - 1, $pack) * $pack;
    }
}
