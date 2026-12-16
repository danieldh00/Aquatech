<?php

namespace Tests\Unit;

use App\Domains\Quotes\LineDiscount;
use App\Domains\Quotes\QuoteMath;
use PHPUnit\Framework\TestCase;

/**
 * The discount of one quote line (Melding: TAK-0079): net price per unit rounded to a cent, line amount = quantity x net
 * price, and the discount of the whole quote on top of the net line amounts.
 */
final class LineDiscountTest extends TestCase
{
    public function test_a_percentage_and_a_fixed_amount_give_the_net_unit_price(): void
    {
        $this->assertSame(5510, LineDiscount::netUnitCents(6122, 'pct', 1000, 0));
        $this->assertSame(5622, LineDiscount::netUnitCents(6122, 'amount', 0, 500));
        $this->assertSame(6122, LineDiscount::netUnitCents(6122, 'pct', 0, 0));
        $this->assertSame(6122, LineDiscount::netUnitCents(6122, null, null, null));
    }

    public function test_a_discount_never_turns_the_price_over_zero(): void
    {
        $this->assertSame(0, LineDiscount::netUnitCents(500, 'amount', 0, 900));
        $this->assertSame(0, LineDiscount::netUnitCents(500, 'pct', 10000, 0));
        $this->assertSame(-400, LineDiscount::netUnitCents(-500, 'amount', 0, 100));
        $this->assertSame(0, LineDiscount::netUnitCents(-500, 'amount', 0, 900));
    }

    public function test_normalize_cuts_the_values(): void
    {
        $this->assertSame(['discount_type' => 'pct', 'discount_bp' => 10000, 'discount_cents' => 0], LineDiscount::normalize('pct', 99999, 50));
        $this->assertSame(['discount_type' => 'amount', 'discount_bp' => 0, 'discount_cents' => 0], LineDiscount::normalize('amount', 500, -3));
        $this->assertSame(['discount_type' => 'pct', 'discount_bp' => 0, 'discount_cents' => 0], LineDiscount::normalize('iets', null, null));
    }

    public function test_the_line_amount_is_quantity_times_net_price(): void
    {
        $line = ['quantity_hundredths' => 1000, 'unit_price_cents' => 6122, 'discount_type' => 'pct', 'discount_bp' => 1000];
        $this->assertSame(55100, LineDiscount::amount($line));
        $this->assertSame(61220, LineDiscount::amount(['quantity_hundredths' => 1000, 'unit_price_cents' => 6122]));
    }

    public function test_the_quote_discount_comes_after_the_line_discounts(): void
    {
        $lines = [
            ['section' => 'materiaal', 'quantity_hundredths' => 1000, 'unit_price_cents' => 6122, 'vat_rate' => 21, 'discount_type' => 'pct', 'discount_bp' => 1000],
            ['section' => 'arbeid', 'quantity_hundredths' => 100, 'unit_price_cents' => 4500, 'vat_rate' => 21],
        ];
        // Net lines: 551,00 + 45,00 = 596,00; a quote discount of 10% takes 59,60 off that.
        $totals = QuoteMath::totals($lines, 'pct', 1000, 0, false);
        $this->assertSame(59600, $totals['subtotal_cents']);
        $this->assertSame(5960, $totals['discount_total_cents']);
        $this->assertSame(53640, $totals['excl_cents']);
        $this->assertSame([['section' => 'materiaal', 'amount_cents' => 55100], ['section' => 'arbeid', 'amount_cents' => 4500]], $totals['sections']);
    }
}
