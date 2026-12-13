<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Articles\PriceRounding;
use App\Domains\Invoices\InvoiceMath;
use App\Domains\Webshop\Promo;
use PHPUnit\Framework\TestCase;

/**
 * The differences with the old app that the parity run found, each as one readable case.
 */
final class GevondenVerschillenTest extends TestCase
{
    public function test_percentage_discount_on_lines_that_almost_cancel_out_stays_per_line(): void
    {
        // A labour credit of -22.022,30 and a sale of 24.544,01 at 21%, 5% discount: the old app took 5% of each
        // category. Spreading the small discount total in proportion was off by tens of cents per category.
        $totals = InvoiceMath::totals([
            ['quantity_hundredths' => -2293, 'unit_price_cents' => 101096, 'vat_rate' => 21, 'revenue_group' => 'arbeid'],
            ['quantity_hundredths' => 1279, 'unit_price_cents' => 191900, 'vat_rate' => 21, 'revenue_group' => 'overig'],
        ], false, 'pct', 500);

        $this->assertSame(6814, $totals['discount_total_cents']);
        $this->assertSame([-2202224, 2331680], array_column($totals['categories'], 'excl_cents'));
        $this->assertSame([-462467, 489653], array_column($totals['categories'], 'vat_cents'));
        $this->assertSame(27186, $totals['vat_cents']);
    }

    public function test_price_factor_rounds_an_exact_half_cent_up(): void
    {
        // 839,70 x 1,15 = 965,655 exactly; a float product (965,65499...) rounded it down.
        $this->assertSame(96566, PriceRounding::priceFrom(83970, '1.1500', 'cent', 'dichtstbij'));
        $this->assertSame(96566, PriceRounding::priceFrom(83970, '1.15', 'cent', 'omhoog'));
    }

    public function test_promo_rounds_the_price_not_the_discount(): void
    {
        // 2989,31 minus 50% = 1494,655: the old app showed 1494,66 (price rounded); the new one rounded the discount
        // to 1494,66 and so showed 1494,65.
        $applied = Promo::apply(298931, new Promo('pct', -5000, null, null), '2026-12-13');
        $this->assertSame(149466, $applied['price']);
        $this->assertTrue($applied['lowered']);
        $this->assertSame(50, $applied['percent']);
    }
}
