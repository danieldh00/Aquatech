<?php

namespace App\Domains\Webshop;

/**
 * Wholesale terms of an article: pack size, minimum order and price tiers. They only apply to wholesale customers
 * (business customers with the wholesale mark); a tier, the fixed discount of the customer and the category discount
 * never add up: the highest one wins (ADR 0045).
 */
final readonly class WholesaleTerms
{
    public const int MAX_TIERS = 5;

    public const int MAX_TIER_BP = 9000;

    public const int MAX_TERM = 100000;

    /**
     * @param  list<array{min_qty: int, discount_bp: int}>  $tiers  ascending by quantity
     */
    public function __construct(public int $packSize, public int $minQty, public array $tiers) {}

    public static function none(): self
    {
        return new self(1, 1, []);
    }

    /**
     * Reads stored tiers; anything malformed is left out.
     *
     * @return list<array{min_qty: int, discount_bp: int}>
     */
    public static function tiersFrom(mixed $stored): array
    {
        $tiers = [];
        foreach (is_array($stored) ? $stored : [] as $tier) {
            if (is_array($tier) && is_int($tier['min_qty'] ?? null) && is_int($tier['discount_bp'] ?? null)) {
                $tiers[] = ['min_qty' => $tier['min_qty'], 'discount_bp' => $tier['discount_bp']];
            }
        }
        usort($tiers, fn (array $left, array $right): int => $left['min_qty'] <=> $right['min_qty']);

        return $tiers;
    }

    /** The smallest quantity a wholesale customer can order: the minimum rounded up to the pack size. */
    public function minimum(): int
    {
        $pack = max(1, $this->packSize);

        return intdiv(max(1, $this->minQty) + $pack - 1, $pack) * $pack;
    }

    /** An explanation when the quantity does not meet the terms, or null. */
    public function problem(int $qty): ?string
    {
        $minimum = $this->minimum();
        if ($qty < $minimum) {
            return $this->packSize > 1
                ? WebshopText::get('minimum_per_pack', ['minimum' => $minimum, 'pack' => $this->packSize])
                : WebshopText::get('minimum', ['minimum' => $minimum]);
        }
        if ($qty % max(1, $this->packSize) !== 0) {
            return WebshopText::get('per_pack', ['pack' => $this->packSize]);
        }

        return null;
    }

    /** The highest tier discount reached by this quantity, in basis points. */
    public function tierDiscount(int $qty): int
    {
        $best = 0;
        foreach ($this->tiers as $tier) {
            if ($qty >= $tier['min_qty'] && $tier['discount_bp'] > $best) {
                $best = $tier['discount_bp'];
            }
        }

        return $best;
    }
}
