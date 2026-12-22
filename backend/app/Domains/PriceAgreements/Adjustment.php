<?php

namespace App\Domains\PriceAgreements;

use App\Support\Money;

/**
 * How a Prijsafspraken rule changes the gross price (ADR 0150): a signed percentage in basis points
 * (-1500 = 15% discount, +1000 = 10% surcharge) or a fixed net price in cents excluding VAT per base unit.
 */
final readonly class Adjustment
{
    private function __construct(public ?int $percentBp, public ?int $netCents) {}

    /** A discount (negative) or surcharge (positive) in basis points. */
    public static function percent(int $basisPoints): self
    {
        return new self($basisPoints, null);
    }

    /** A fixed price in cents excluding VAT per base unit. */
    public static function net(int $cents): self
    {
        return new self(null, $cents);
    }

    /**
     * The price after this adjustment.
     *
     * @param  int  $grossCents  the gross price excluding VAT of what is sold (a packaging: its own gross price)
     * @param  int  $factor  base units in what is sold; a net price is per base unit
     */
    public function on(int $grossCents, int $factor = 1): int
    {
        if ($this->netCents !== null) {
            return $this->netCents * $factor;
        }
        $percent = $this->percentBp ?? 0;

        return max(1, Money::mulDiv($grossCents, Money::WHOLE_BP + $percent, Money::WHOLE_BP));
    }

    /** Whether this lowers the price by a percentage (only such a rule is blocked by "Geen klantkorting"). */
    public function isPercentDiscount(): bool
    {
        return $this->percentBp !== null && $this->percentBp < 0;
    }

    /** Whether this raises the price by a percentage: only for Installatie quotes (ADR 0172). */
    public function isSurcharge(): bool
    {
        return $this->percentBp !== null && $this->percentBp > 0;
    }
}
