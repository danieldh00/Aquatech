<?php

namespace App\Domains\Purchasing;

/**
 * Amounts from a price list and shares of an amount, in whole cents with half a cent away from zero (ADR 0009).
 */
final class Money
{
    /**
     * An amount in euros as text (102,00 / 1.234,56 / 4.5 / € 3) to cents; false when it is not a non-negative amount
     * of at most one million.
     */
    public static function parseCents(string $text): int|false
    {
        $clean = str_replace(['€', ' ', "\u{00A0}"], '', $text);
        $comma = strrpos($clean, ',');
        $dot = strrpos($clean, '.');
        if ($comma !== false && $dot !== false) {
            // The last separator is the decimal one; the other groups thousands.
            $clean = $comma > $dot ? str_replace(',', '.', str_replace('.', '', $clean)) : str_replace(',', '', $clean);
        } elseif ($comma !== false) {
            $clean = str_replace(',', '.', $clean);
        }
        if (preg_match('/^(\d{1,7})(?:\.(\d{1,6}))?$/', $clean, $parts) !== 1) {
            return false;
        }
        $fraction = str_pad($parts[2] ?? '', 6, '0');
        $micro = (int) $parts[1] * 1_000_000 + (int) $fraction;
        $cents = intdiv($micro + 5_000, 10_000);

        return $cents > 100_000_000 ? false : $cents;
    }

    /** Amount x numerator / denominator in whole cents, half away from zero. */
    public static function share(int $cents, int $numerator, int $denominator): int
    {
        $product = $cents * $numerator;
        $rounded = intdiv(abs($product) * 2 + $denominator, $denominator * 2);

        return $product < 0 ? -$rounded : $rounded;
    }
}
