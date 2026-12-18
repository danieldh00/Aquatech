<?php

namespace Tests\Unit\Domains\Purchasing;

use App\Domains\Purchasing\Shipments\Transport\Units\ShipmentUnits;
use PHPUnit\Framework\TestCase;

/**
 * Shipment units (Melding: TAK-0035): cleaning, girth, the smallest stacking when colli are taped together and the
 * check against the limits of a service.
 */
final class ShipmentUnitsTest extends TestCase
{
    public function test_girth_is_the_longest_side_plus_twice_the_other_two(): void
    {
        $this->assertSame(2300, ShipmentUnits::girth(400, 500, 500));
    }

    public function test_two_rolls_flat_on_each_other_is_the_smallest_stacking(): void
    {
        $roll = ['length_mm' => 500, 'width_mm' => 500, 'height_mm' => 200];
        $options = ShipmentUnits::stackings([$roll, $roll]);

        $this->assertSame(['label' => 'Op elkaar', 'length_mm' => 500, 'width_mm' => 500, 'height_mm' => 400, 'girth_mm' => 2300], $options[0]);
        $this->assertSame(['label' => 'Naast elkaar', 'length_mm' => 1000, 'width_mm' => 500, 'height_mm' => 200, 'girth_mm' => 2400], $options[1]);
        $this->assertCount(2, $options);
    }

    public function test_a_pallet_gets_its_footprint_and_bad_rows_are_dropped(): void
    {
        $units = ShipmentUnits::clean([
            ['kind' => 'europallet', 'quantity' => 2, 'length_mm' => 1, 'width_mm' => 1, 'height_mm' => 1400, 'weight_grams' => 320000, 'contents' => ' Koppelingen '],
            ['kind' => 'kist', 'quantity' => 1],
            ['kind' => 'colli', 'quantity' => 0, 'length_mm' => 500, 'parts' => [['kind' => 'colli', 'quantity' => 1, 'length_mm' => 500, 'parts' => [['kind' => 'colli']]]]],
        ]);

        $this->assertCount(2, $units);
        $this->assertSame([1200, 800, 1400], [$units[0]['length_mm'], $units[0]['width_mm'], $units[0]['height_mm']]);
        $this->assertSame('Koppelingen', $units[0]['contents']);
        $this->assertSame(1, $units[1]['quantity']);
        $this->assertArrayNotHasKey('parts', $units[1]['parts'][0]);
    }

    public function test_the_check_warns_per_collo_with_a_split_proposal_and_checks_pallets_on_weight_only(): void
    {
        $units = ShipmentUnits::clean([
            ['kind' => 'colli', 'quantity' => 1, 'length_mm' => 500, 'width_mm' => 400, 'height_mm' => 400, 'weight_grams' => 12000],
            ['kind' => 'colli', 'quantity' => 1, 'length_mm' => 950, 'width_mm' => 950, 'height_mm' => 250, 'weight_grams' => 27500],
            ['kind' => 'europallet', 'quantity' => 1, 'height_mm' => 2000, 'weight_grams' => 900000],
        ]);
        $limits = ['max_girth_mm' => 3000, 'max_length_mm' => 1750, 'max_weight_grams' => 31500, 'max_pallet_weight_grams' => 800000];

        $problems = ShipmentUnits::check($units, $limits);

        $this->assertCount(2, $problems);
        $this->assertSame(['index' => 1, 'message' => 'Collo 2: gordelmaat 335 cm, max 300 cm.', 'split_into' => 2], $problems[0]);
        $this->assertSame(['index' => 2, 'message' => 'Pallet 3: gewicht 900 kg, max 800 kg.', 'split_into' => 2], $problems[1]);
        $this->assertSame([], ShipmentUnits::check($units, ShipmentUnits::noLimits()));
    }
}
