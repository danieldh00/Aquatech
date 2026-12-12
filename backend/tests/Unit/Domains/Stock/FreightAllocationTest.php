<?php

namespace Tests\Unit\Domains\Stock;

use App\Domains\Stock\CostLayers;
use App\Domains\Stock\Freight\FreightAllocation;
use App\Domains\Stock\Freight\FreightRules;
use App\Domains\Stock\Freight\FreightSetup;
use App\Domains\Stock\Freight\Percent;
use PHPUnit\Framework\TestCase;

/** The spread of a freight invoice over one shipment (ADR 0120): always exactly the invoice amount, in whole cents. */
final class FreightAllocationTest extends TestCase
{
    /**
     * @return array{mode: string, pct_bp: int, per_quantity: int|null, ldm: string|null}
     */
    private static function percentage(int $basisPoints = 300): array
    {
        return ['mode' => FreightRules::PERCENTAGE, 'pct_bp' => $basisPoints, 'per_quantity' => null, 'ldm' => null];
    }

    /**
     * @return array{mode: string, pct_bp: int, per_quantity: int|null, ldm: string|null}
     */
    private static function perUnit(int $units, string $ldm): array
    {
        return ['mode' => FreightRules::PER_UNIT, 'pct_bp' => 300, 'per_quantity' => $units * 10000, 'ldm' => $ldm];
    }

    public function test_only_percentages_spread_the_whole_invoice_by_purchase_value(): void
    {
        $result = FreightAllocation::allocate(9000, [
            ['id' => 'a', 'quantity' => 100 * 10000, 'unit_cost_cents' => 200, 'rule' => self::percentage()],
            ['id' => 'b', 'quantity' => 50 * 10000, 'unit_cost_cents' => 200, 'rule' => self::percentage(500)],
        ]);

        $this->assertSame(FreightAllocation::BY_VALUE, $result['basis']);
        $this->assertSame(['a' => 6000, 'b' => 3000], $result['amounts']);
    }

    public function test_percentage_first_and_the_rest_by_loading_metres(): void
    {
        // a: 3% of 100 x 2 euro = 6 euro; the rest (94 euro) over b and c by LDM: b = 240/120 x 0.4 = 0.8, c = 10/10 x 0.4 = 0.4.
        $result = FreightAllocation::allocate(10000, [
            ['id' => 'a', 'quantity' => 100 * 10000, 'unit_cost_cents' => 200, 'rule' => self::percentage()],
            ['id' => 'b', 'quantity' => 240 * 10000, 'unit_cost_cents' => 50, 'rule' => self::perUnit(120, '0.4')],
            ['id' => 'c', 'quantity' => 10 * 10000, 'unit_cost_cents' => null, 'rule' => self::perUnit(10, '0.4')],
        ]);

        $this->assertSame(FreightAllocation::BY_RULES, $result['basis']);
        $this->assertSame(600, $result['amounts']['a']);
        $this->assertSame(10000, array_sum($result['amounts']));
        $this->assertSame([6267, 3133], [$result['amounts']['b'], $result['amounts']['c']]);
    }

    public function test_percentages_above_the_invoice_fall_back_to_purchase_value(): void
    {
        $result = FreightAllocation::allocate(100, [
            ['id' => 'a', 'quantity' => 100 * 10000, 'unit_cost_cents' => 1000, 'rule' => self::percentage()],
            ['id' => 'b', 'quantity' => 1 * 10000, 'unit_cost_cents' => 1000, 'rule' => self::perUnit(1, '0.4')],
        ]);

        $this->assertSame(FreightAllocation::BY_VALUE, $result['basis']);
        $this->assertSame(['a' => 99, 'b' => 1], $result['amounts']);
    }

    public function test_without_any_purchase_value_it_spreads_by_quantity(): void
    {
        $result = FreightAllocation::allocate(1000, [
            ['id' => 'a', 'quantity' => 3 * 10000, 'unit_cost_cents' => null, 'rule' => self::percentage()],
            ['id' => 'b', 'quantity' => 1 * 10000, 'unit_cost_cents' => 0, 'rule' => self::percentage()],
        ]);

        $this->assertSame(['a' => 750, 'b' => 250], $result['amounts']);
    }

    public function test_rounding_difference_goes_to_the_largest_share_and_the_total_is_exact(): void
    {
        $lines = [];
        foreach (['a', 'b', 'c'] as $id) {
            $lines[] = ['id' => $id, 'quantity' => 10000, 'unit_cost_cents' => 100, 'rule' => self::percentage()];
        }
        $this->assertSame(100, array_sum(FreightAllocation::allocate(100, $lines)['amounts']));
        $this->assertSame(['a' => 1, 'b' => 0, 'c' => 0], FreightAllocation::allocate(1, $lines)['amounts']);
        $this->assertSame(2, array_sum(FreightAllocation::allocate(2, $lines)['amounts']));
        $this->assertSame([], FreightAllocation::allocate(500, [])['amounts']);
    }

    public function test_freight_share_of_issues_adds_up_to_the_freight_of_the_layer(): void
    {
        // Freight 1000 cents on 3 units: taking 1, 1 and 1 gives 333 + 334 + 333.
        $remaining = 30000;
        $taken = 0;
        foreach ([10000, 10000, 10000] as $quantity) {
            $taken += CostLayers::freightShare(1000, 30000, $remaining) - CostLayers::freightShare(1000, 30000, $remaining - $quantity);
            $remaining -= $quantity;
        }
        $this->assertSame(1000, $taken);
    }

    public function test_rule_order_and_fallback_with_a_warning(): void
    {
        $config = ['default_pct_bp' => 300, 'units' => FreightSetup::DEFAULT_UNITS];
        $category = ['mode' => FreightRules::PERCENTAGE, 'pct_bp' => 500, 'per_quantity' => null, 'unit' => ''];
        $group = ['mode' => FreightRules::PER_UNIT, 'pct_bp' => null, 'per_quantity' => 120 * 10000, 'unit' => 'europallet'];

        $this->assertSame('standaard', FreightRules::resolve([], $config)['source']);
        $this->assertSame(500, FreightRules::resolve([['source' => 'artikel', 'rule' => null], ['source' => 'hoofdcategorie', 'rule' => $category]], $config)['pct_bp']);
        $resolved = FreightRules::resolve([['source' => 'artikel', 'rule' => null], ['source' => 'artikelgroep', 'rule' => $group], ['source' => 'categorie', 'rule' => $category]], $config);
        $this->assertSame(['per_eenheid', 'artikelgroep', '0.4'], [$resolved['mode'], $resolved['source'], $resolved['ldm']]);

        $broken = FreightRules::resolve([['source' => 'artikel', 'rule' => [...$group, 'unit' => 'weg']]], $config);
        $this->assertSame([FreightRules::PERCENTAGE, 300], [$broken['mode'], $broken['pct_bp']]);
        $this->assertNotNull($broken['warning']);
        $percentageWithoutValue = FreightRules::resolve([['source' => 'artikel', 'rule' => [...$category, 'pct_bp' => null]]], $config);
        $this->assertSame(300, $percentageWithoutValue['pct_bp']);
    }

    public function test_percent_and_units_are_cleaned(): void
    {
        $this->assertSame(250, Percent::parse('2,5'));
        $this->assertSame('2.5', Percent::format(250));
        $this->assertNull(Percent::parse('101'));
        $this->assertNull(Percent::parse('-1'));
        $this->assertSame([['key' => 'pallet', 'label' => 'Pallet', 'ldm' => '0.4']], FreightSetup::cleanUnits([
            ['label' => 'Pallet', 'ldm' => 0.4], ['label' => 'Pallet', 'ldm' => 1], ['label' => '', 'ldm' => 1], ['label' => 'Te lang', 'ldm' => 101], 'niets',
        ]));
    }
}
