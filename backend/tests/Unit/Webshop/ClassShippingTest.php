<?php

namespace Tests\Unit\Webshop;

use App\Domains\Webshop\ShippingClasses\ClassShipping;
use App\Domains\Webshop\ShippingClasses\IslandPostcodes;
use PHPUnit\Framework\TestCase;

/**
 * The shipping cost from shipping classes (Melding: TAK-0080, ADR 0152), with the example of the request: a pump
 * (Doos/rol) and a drip hose (Losse bulk) cost the Losse bulk rate once.
 */
final class ClassShippingTest extends TestCase
{
    /**
     * @return array{id: string, name: string, sort: int, rate_cents: int, free_private_cents: int|null, free_business_cents: int|null, free_wholesale_cents: int|null, pickup_only: bool, island_rule: string, island_surcharge_cents: int, max_weight_grams: int|null, max_girth_mm: int|null, max_length_mm: int|null}
     */
    private static function shippingClass(string $name, int $sort, int $rate, ?int $private, ?int $business, ?int $wholesale, string $island = 'normaal', int $surcharge = 0, bool $pickup = false): array
    {
        return ['id' => 'id-'.$sort, 'name' => $name, 'sort' => $sort, 'rate_cents' => $rate, 'free_private_cents' => $private, 'free_business_cents' => $business, 'free_wholesale_cents' => $wholesale, 'pickup_only' => $pickup, 'island_rule' => $island, 'island_surcharge_cents' => $surcharge, 'max_weight_grams' => null, 'max_girth_mm' => null, 'max_length_mm' => null];
    }

    public function test_the_heaviest_class_is_charged_once_with_the_threshold_of_the_customer_type(): void
    {
        $box = self::shippingClass('Doos/rol (DPD)', 0, 740, 15000, 30000, 75000, 'toeslag', 1000);
        $bulk = self::shippingClass('Losse bulk', 1, 3500, 50000, 75000, 100000, 'toeslag', 2500);

        $quote = ClassShipping::quote([$box, $bulk], ['Pomp PF230', 'Druppelslang 100 m'], ClassShipping::BUSINESS, 25300, null);
        $this->assertSame('Losse bulk', $quote['class']['name'] ?? null);
        $this->assertSame(3500, $quote['shipping_excl_cents']);
        $this->assertSame(49700, $quote['remaining_cents']);

        $texel = ClassShipping::quote([$box, $bulk], ['Pomp', 'Slang'], ClassShipping::BUSINESS, 80000, 'Texel');
        $this->assertTrue($texel['free']);
        $this->assertSame(0, $texel['shipping_excl_cents']);
        $this->assertSame(2500, $texel['island_surcharge_cents']);
        $this->assertSame(2500, $texel['total_excl_cents']);

        $this->assertNull(ClassShipping::quote([$bulk], ['Slang'], ClassShipping::WHOLESALE, 100000, null)['remaining_cents']);
        $this->assertSame(0, ClassShipping::quote([$bulk], ['Slang'], ClassShipping::WHOLESALE, 100000, null)['shipping_excl_cents']);
    }

    public function test_an_empty_threshold_is_never_free_and_no_class_is_inactive(): void
    {
        $pallet = self::shippingClass('Europallet', 2, 6500, null, 150000, 150000, 'niet');
        $quote = ClassShipping::quote([$pallet], ['Pomp'], ClassShipping::PRIVATE, 9999999, null);
        $this->assertFalse($quote['free']);
        $this->assertSame(6500, $quote['shipping_excl_cents']);
        $this->assertNull($quote['remaining_cents']);

        $this->assertFalse(ClassShipping::quote([null], ['Los'], ClassShipping::PRIVATE, 100, null)['active']);
    }

    public function test_pickup_only_and_islands_without_delivery_block_delivery_and_name_the_articles(): void
    {
        $box = self::shippingClass('Doos/rol (DPD)', 0, 740, 15000, 30000, 75000, 'toeslag', 1000);
        $pallet = self::shippingClass('Europallet', 2, 6500, null, 150000, 150000, 'niet');
        $pickup = self::shippingClass('Alleen afhalen', 5, 0, null, null, null, 'normaal', 0, true);

        $island = ClassShipping::quote([$box, $pallet], ['Pomp', 'Bak'], ClassShipping::PRIVATE, 1000, 'Ameland');
        $this->assertFalse($island['delivery_possible']);
        $this->assertSame('eiland', $island['blocked_reason']);
        $this->assertSame(['Bak'], $island['blocked_articles']);
        $this->assertSame(0, $island['total_excl_cents']);

        $only = ClassShipping::quote([$box, $pickup], ['Pomp', 'Grind'], ClassShipping::PRIVATE, 1000, null);
        $this->assertSame('alleen_afhalen', $only['blocked_reason']);
        $this->assertSame(['Grind'], $only['blocked_articles']);
    }

    public function test_island_postcodes_are_found_by_their_first_four_digits(): void
    {
        $ranges = IslandPostcodes::clean([['name' => 'Texel', 'from' => 1791, 'to' => 1797], ['name' => 'Fout', 'from' => 99, 'to' => 1], 'x']);
        $this->assertCount(1, $ranges);
        $this->assertSame('Texel', IslandPostcodes::islandOf('1796 AB', $ranges));
        $this->assertSame('Texel', IslandPostcodes::islandOf('1791ab', $ranges));
        $this->assertNull(IslandPostcodes::islandOf('1798 AA', $ranges));
        $this->assertNull(IslandPostcodes::islandOf(null, $ranges));
    }
}
