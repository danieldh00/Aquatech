<?php

namespace Tests\Unit\Domains\Invoices;

use App\Domains\Invoices\Http\InvoiceData;
use App\Domains\Invoices\Http\InvoiceRequest;
use App\Domains\Invoices\InvoiceMath;
use PHPUnit\Framework\TestCase;

/**
 * The money core of an invoice: line amounts, discount, VAT per rate and the spread over revenue categories (ADR 0050).
 */
final class InvoiceMathTest extends TestCase
{
    public function test_line_amount_rounds_half_a_cent_away_from_zero(): void
    {
        $this->assertSame(1500, InvoiceMath::lineAmount(150, 1000));
        // 0,33 x 1,99 = 0,6567.
        $this->assertSame(66, InvoiceMath::lineAmount(33, 199));
        $this->assertSame(-66, InvoiceMath::lineAmount(-33, 199));
        // 0,5 x 0,01 = 0,005: up to a cent.
        $this->assertSame(1, InvoiceMath::lineAmount(50, 1));
    }

    public function test_allocate_always_adds_up_to_the_total(): void
    {
        $shares = InvoiceMath::allocate(100, ['a' => 1, 'b' => 1, 'c' => 1]);
        $this->assertSame(100, array_sum($shares));
        $this->assertSame([34, 33, 33], array_values($shares));
        $this->assertSame(-100, array_sum(InvoiceMath::allocate(-100, ['a' => -1, 'b' => -2])));
        $this->assertSame(['a' => 0], InvoiceMath::allocate(0, ['a' => 5]));
        $this->assertSame(['a' => 7, 'b' => 0], InvoiceMath::allocate(7, ['a' => 0, 'b' => 0]));
    }

    public function test_discount_percentage_or_amount_never_above_the_lines(): void
    {
        $this->assertSame(1000, InvoiceMath::discount(10000, 'pct', 1000, 0));
        $this->assertSame(500, InvoiceMath::discount(10000, 'amount', 0, 500));
        $this->assertSame(10000, InvoiceMath::discount(10000, 'amount', 0, 99999));
        // A credit gets a negative discount.
        $this->assertSame(-500, InvoiceMath::discount(-10000, 'amount', 0, 500));
        $this->assertSame(10000, InvoiceMath::discount(10000, 'pct', 20000, 0));
    }

    public function test_totals_per_rate_with_discount_spread_over_the_categories(): void
    {
        $totals = InvoiceMath::totals([
            ['quantity_hundredths' => 100, 'unit_price_cents' => 10000, 'vat_rate' => 21, 'revenue_group' => 'producten'],
            ['quantity_hundredths' => 100, 'unit_price_cents' => 5000, 'vat_rate' => 9, 'revenue_group' => 'producten'],
            ['quantity_hundredths' => 200, 'unit_price_cents' => 2500, 'vat_rate' => 21, 'revenue_group' => 'arbeid'],
        ], false, 'amount', 0, 3000);

        $this->assertSame(20000, $totals['subtotal_cents']);
        $this->assertSame(3000, $totals['discount_total_cents']);
        $this->assertSame(17000, $totals['excl_cents']);
        $excl = array_sum(array_column($totals['categories'], 'excl_cents'));
        $this->assertSame(17000, $excl);
        $vat = array_sum(array_column($totals['vat'], 'vat_cents'));
        $this->assertSame($vat, $totals['vat_cents']);
        $this->assertSame(17000 + $vat, $totals['total_cents']);
        // 21% over 12750, 9% over 4250.
        $this->assertSame(2678 + 383, $vat);
    }

    public function test_prices_incl_keep_the_total_and_take_the_vat_out(): void
    {
        $totals = InvoiceMath::totals([
            ['quantity_hundredths' => 300, 'unit_price_cents' => 1299, 'vat_rate' => 21, 'revenue_group' => 'producten'],
            ['quantity_hundredths' => 100, 'unit_price_cents' => 720, 'vat_rate' => 21, 'revenue_group' => 'overig'],
        ], true);

        $this->assertSame(3897 + 720, $totals['total_cents']);
        $this->assertSame($totals['total_cents'], $totals['excl_cents'] + $totals['vat_cents']);
    }

    public function test_reverse_charge_and_deposit_lines(): void
    {
        $reverse = InvoiceMath::totals([['quantity_hundredths' => 100, 'unit_price_cents' => 10000, 'vat_rate' => 21, 'revenue_group' => 'producten']], false, reverseCharge: true);
        $this->assertSame(0, $reverse['vat_cents']);
        $this->assertSame(10000, $reverse['total_cents']);

        // The discount never touches a deposit line.
        $deposit = InvoiceMath::totals([
            ['quantity_hundredths' => 100, 'unit_price_cents' => 10000, 'vat_rate' => 21, 'revenue_group' => 'producten'],
            ['quantity_hundredths' => 100, 'unit_price_cents' => -4000, 'vat_rate' => 21, 'revenue_group' => 'producten', 'is_deposit' => true],
        ], false, 'pct', 1000);
        $this->assertSame(1000, $deposit['discount_total_cents']);
        $this->assertSame(5000, $deposit['excl_cents']);
    }

    public function test_quantity_text_both_ways(): void
    {
        $this->assertSame(125, InvoiceRequest::hundredths('1,25'));
        $this->assertSame(-150, InvoiceRequest::hundredths('-1.5'));
        $this->assertSame(200, InvoiceRequest::hundredths('2'));
        $this->assertSame('1.25', InvoiceData::quantity(125));
        $this->assertSame('-1.5', InvoiceData::quantity(-150));
        $this->assertSame('2', InvoiceData::quantity(200));
    }
}
