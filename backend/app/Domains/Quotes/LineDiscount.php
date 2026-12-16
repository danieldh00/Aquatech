<?php

namespace App\Domains\Quotes;

use App\Domains\Invoices\InvoiceMath;
use App\Support\Money;

/**
 * The discount of one quote line (TAK-0079): a percentage of, or a fixed amount off, the unit price excl. VAT. The unit
 * price stays the gross price; the net price per unit (rounded to a cent) times the quantity is the line amount. The
 * discount of the whole quote is applied afterwards, over the sum of the net line amounts.
 *
 * @phpstan-type DiscountFields array{discount_type?: string|null, discount_bp?: int|null, discount_cents?: int|null}
 */
final class LineDiscount
{
    /** A fixed amount is cut to the unit price, a percentage to 0-100%; anything else is no discount. */
    public static function normalize(?string $type, ?int $bp, ?int $cents): array
    {
        if ($type === 'amount') {
            return ['discount_type' => 'amount', 'discount_bp' => 0, 'discount_cents' => max(0, min(1_000_000_000, $cents ?? 0))];
        }

        return ['discount_type' => 'pct', 'discount_bp' => max(0, min(Money::WHOLE_BP, $bp ?? 0)), 'discount_cents' => 0];
    }

    /** True when the line has a discount that changes the price. */
    public static function has(?string $type, ?int $bp, ?int $cents): bool
    {
        return $type === 'amount' ? ($cents ?? 0) > 0 : ($bp ?? 0) > 0;
    }

    /**
     * The net price per unit in cents. A discount never makes a positive price negative (and a credit line, with a negative
     * price, is discounted towards zero in the same way).
     */
    public static function netUnitCents(int $unitPriceCents, ?string $type, ?int $bp, ?int $cents): int
    {
        if (! self::has($type, $bp, $cents)) {
            return $unitPriceCents;
        }
        $off = $type === 'amount' ? min(max(0, $cents ?? 0), abs($unitPriceCents)) : Money::mulDiv(abs($unitPriceCents), min($bp ?? 0, Money::WHOLE_BP), Money::WHOLE_BP);
        $off = min($off, abs($unitPriceCents));

        return $unitPriceCents >= 0 ? $unitPriceCents - $off : $unitPriceCents + $off;
    }

    /**
     * The amount of a line: quantity x net price per unit.
     *
     * @param  array{quantity_hundredths: int, unit_price_cents: int, discount_type?: string|null, discount_bp?: int|null, discount_cents?: int|null}  $line
     */
    public static function amount(array $line): int
    {
        return InvoiceMath::lineAmount($line['quantity_hundredths'], self::netUnitCents($line['unit_price_cents'], $line['discount_type'] ?? null, $line['discount_bp'] ?? null, $line['discount_cents'] ?? null));
    }
}
