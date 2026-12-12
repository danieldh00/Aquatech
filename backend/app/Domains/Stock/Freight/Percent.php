<?php

namespace App\Domains\Stock\Freight;

/**
 * Percentages with two decimals as whole basis points (300 = 3%), so the freight rules stay exact.
 */
final class Percent
{
    /** A decimal percentage ("3", "2.5", "12,75") to basis points; null when it is not a number from 0 to 100. */
    public static function parse(mixed $value): ?int
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }
        if (! is_string($value) || preg_match('/^(\d{1,3})(?:[.,](\d{1,2})\d*)?$/', trim($value), $match) !== 1) {
            return null;
        }
        $basisPoints = (int) $match[1] * 100 + (int) str_pad($match[2] ?? '', 2, '0');

        return $basisPoints <= 10000 ? $basisPoints : null;
    }

    /** Basis points to decimal text without trailing zeros ("3", "2.5"). */
    public static function format(int $basisPoints): string
    {
        $fraction = rtrim(str_pad((string) ($basisPoints % 100), 2, '0', STR_PAD_LEFT), '0');

        return intdiv($basisPoints, 100).($fraction === '' ? '' : '.'.$fraction);
    }
}
