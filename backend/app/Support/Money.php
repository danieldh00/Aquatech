<?php

namespace App\Support;

/**
 * Money in whole cents (ADR 0009, ADR 0016). Every rounding goes half a cent away from zero, with integer arithmetic
 * only, so 1,005 never becomes 1,00 and a credit is the exact mirror of the invoice.
 */
final class Money
{
    /** Basis points in one whole: 10000 bp = 100%. */
    public const int WHOLE_BP = 10000;

    /**
     * value x numerator / denominator, rounded half away from zero. The denominator must be positive.
     */
    public static function mulDiv(int $value, int $numerator, int $denominator): int
    {
        $product = $value * $numerator;
        $sign = $product < 0 ? -1 : 1;

        return $sign * intdiv(2 * abs($product) + $denominator, 2 * $denominator);
    }

    /** The amount minus a discount in basis points (1250 = 12,50%). */
    public static function percentOff(int $cents, int $discountBp): int
    {
        return $discountBp <= 0 ? $cents : self::mulDiv($cents, self::WHOLE_BP - $discountBp, self::WHOLE_BP);
    }

    /** The VAT over an amount excluding VAT, at a whole-percent rate. */
    public static function vatOf(int $exclCents, int $ratePct): int
    {
        return self::mulDiv($exclCents, $ratePct, 100);
    }

    /** The amount including VAT. */
    public static function incl(int $exclCents, int $ratePct): int
    {
        return $exclCents + self::vatOf($exclCents, $ratePct);
    }

    /** The VAT inside an amount that already includes it. */
    public static function vatInside(int $inclCents, int $ratePct): int
    {
        return $inclCents - self::mulDiv($inclCents, 100, 100 + $ratePct);
    }
}
