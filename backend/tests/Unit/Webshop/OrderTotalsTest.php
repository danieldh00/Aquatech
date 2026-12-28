<?php

namespace Tests\Unit\Webshop;

use App\Domains\Invoices\InvoiceMath;
use App\Domains\Webshop\Checkout\CheckoutTotals;
use App\Domains\Webshop\Orders\ManualOrders;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Storefront\Models\OrderPageModel;
use App\Support\Money;
use PHPUnit\Framework\TestCase;

/**
 * The order totals with shipping equal the invoice of that order to the cent: VAT once per rate over the lines and the
 * shipping together, as InvoiceMath computes it (Melding: TAK-0332).
 */
final class OrderTotalsTest extends TestCase
{
    public function test_business_order_with_shipping_equals_its_invoice(): void
    {
        // Lines 10,01 + shipping 5,02 excl. VAT: VAT over 15,03 = 3,16 (not 2,10 + 1,05 = 3,15).
        $totals = ManualOrders::totals([self::line(1001, 21, true)], true, 502, false);

        $this->assertSame(1503, $totals['excl_cents']);
        $this->assertSame(316, $totals['vat_cents']);
        $this->assertSame(1819, $totals['incl_cents']);
        $this->assertSame(106, $totals['shipping_vat_cents']);
        $this->assertSame([['rate' => 21, 'excl_cents' => 1503, 'vat_cents' => 316]], $totals['by_rate']);
        $this->assertSame(1819, self::invoiceOf([[1001, 21]], 502, false)['total_cents']);
    }

    public function test_every_order_equals_its_invoice_in_total_and_vat(): void
    {
        foreach ([true, false] as $business) {
            foreach (range(1, 40) as $step) {
                $lineCents = 1000 + $step * 7;
                $shippingExcl = 495 + $step * 3;
                $lines = [self::line($lineCents, 21, $business), self::line(250 + $step, 9, $business)];
                $order = ManualOrders::totals($lines, $business, $shippingExcl, false);
                $invoice = self::invoiceOf([[$lineCents, 21], [250 + $step, 9]], $shippingExcl, ! $business);

                $this->assertSame($invoice['total_cents'], $order['incl_cents'], "total, business={$business}, step {$step}");
                $this->assertSame($invoice['vat_cents'], $order['vat_cents'], "VAT, business={$business}, step {$step}");
                $this->assertSame($order['incl_cents'], $order['excl_cents'] + $order['vat_cents']);
            }
        }
    }

    public function test_private_order_keeps_its_total_and_shipping_price(): void
    {
        // A private customer pays the line prices incl. VAT plus the shipping incl. VAT, unchanged.
        $totals = ManualOrders::totals([self::line(1211, 21, false)], false, 502, false);

        $this->assertSame(1211 + 502 + 105, $totals['incl_cents']);
        $this->assertSame(105, $totals['shipping_vat_cents']);
    }

    public function test_shifted_vat_and_no_shipping(): void
    {
        $shifted = ManualOrders::totals([['vat_rate' => 0, 'line_excl_cents' => 1001, 'line_incl_cents' => 1001]], true, 502, true);
        $this->assertSame(['excl_cents' => 1503, 'vat_cents' => 0, 'incl_cents' => 1503, 'shipping_vat_cents' => 0], array_intersect_key($shifted, array_flip(['excl_cents', 'vat_cents', 'incl_cents', 'shipping_vat_cents'])));

        $pickup = ManualOrders::totals([self::line(1001, 21, true)], true, 0, false);
        $this->assertSame(210, $pickup['vat_cents']);
        $this->assertSame(0, $pickup['shipping_vat_cents']);
    }

    public function test_the_checkout_shows_the_amount_the_order_charges(): void
    {
        // Every shipping price of 3 to 20 euros, for a private and a business buyer (Melding: TAK-0546, TAK-0567).
        foreach ([true, false] as $business) {
            foreach (range(300, 2000) as $shippingIncl) {
                $lines = [self::line(1001 + $shippingIncl % 97, 21, $business), self::line(333, 9, $business)];
                $option = ['method' => 'dpd', 'label' => 'DPD', 'price' => $shippingIncl / 100, 'free' => false, 'free_from' => 0.0, 'available' => true, 'reason' => '', 'note' => '', 'lead' => null, 'lead_text' => '', 'shipping_class' => null];
                $cart = ['lines' => array_map(static fn (array $line): array => [
                    'article_id' => '', 'code' => 'A', 'name' => 'A', 'qty' => 1, 'stock_per' => 1, 'weight_grams' => null, 'vat_rate' => $line['vat_rate'], 'unit_excl' => 0.0, 'unit_incl' => 0.0,
                    'line_total' => $line['line_incl_cents'] / 100, 'line_excl' => $business ? $line['line_excl_cents'] / 100 : null, 'enough' => true, 'pack_problem' => null, 'lead_override' => null,
                ], $lines), 'missing' => [], 'ok' => true, 'prices_excl' => $business, 'total' => 0.0, 'by_rate' => [], 'blocked' => [], 'shipping_class' => null];
                $shown = CheckoutTotals::of($cart, $option, $business, 'NL', '', '');
                // What the order gets from this checkout (CheckoutFormController::newOrder, OrderPlacer::place).
                $order = ManualOrders::totals($lines, $business, (int) round($shown['shipping']['price_excl'] * 100), false, (int) round(($shown['shipping']['price'] - $shown['shipping']['price_excl']) * 100));

                $this->assertSame($order['incl_cents'], (int) round($shown['total'] * 100), "total, business={$business}, shipping {$shippingIncl}");
                if (! $business) {
                    $this->assertSame($shippingIncl, (int) round($shown['shipping']['price'] * 100), 'the price of the settings');
                    $this->assertSame($shippingIncl, $order['shipping_excl_cents'] + $order['shipping_vat_cents']);
                    $this->assertSame(array_sum(array_column($lines, 'line_incl_cents')) + $shippingIncl, $order['incl_cents']);
                }
            }
        }
        // An order from before keeps what was charged: its own shipping VAT stays (Melding: TAK-0567).
        $this->assertSame(999, ManualOrders::totals([], false, 826, false, 173)['incl_cents']);
        $this->assertSame(1000, ManualOrders::totals([], false, 826, false, 174)['incl_cents']);
    }

    public function test_the_vat_rows_of_the_order_page_are_those_of_the_order(): void
    {
        $line = self::line(1001, 21, true);
        $rows = ManualOrders::vatRowsOf([$line], ['prices_excl' => true, 'shipping_excl_cents' => 502, 'shipping_vat_cents' => 106, 'vat_shifted' => false, 'excl_cents' => 1503, 'vat_cents' => 316]);
        $order = OrderPageModel::fromApi([
            'customer_group' => 'zakelijk', 'prices_excl' => true, 'shipping_excl_cents' => 502, 'shipping_vat_cents' => 106, 'vat_shifted' => false,
            'excl_cents' => 1503, 'vat_cents' => 316, 'total_incl_cents' => 1819, 'lines' => [$line],
        ], false);

        $this->assertSame([['rate' => 21, 'excl_cents' => 1503, 'vat_cents' => 316]], $rows);
        $this->assertEquals(['total' => 18.19, 'byRate' => [['rate' => 21, 'excl' => 15.03, 'vat' => 3.16, 'incl' => 18.19]]], $order['totals']);
    }

    /**
     * One order line of one piece: excl. VAT for a business order, incl. VAT for a private one.
     *
     * @return array{vat_rate: int, line_excl_cents: int, line_incl_cents: int}
     */
    private static function line(int $cents, int $rate, bool $business): array
    {
        return $business
            ? ['vat_rate' => $rate, 'line_excl_cents' => $cents, 'line_incl_cents' => Money::incl($cents, $rate)]
            : ['vat_rate' => $rate, 'line_excl_cents' => $cents - Money::vatInside($cents, $rate), 'line_incl_cents' => $cents];
    }

    /**
     * The invoice of an order as WebOrderInvoicer builds it: the lines and the shipping as a line at 21%.
     *
     * @param  list<array{0: int, 1: int}>  $lines  price (in the price mode of the invoice) and VAT rate
     * @return array{total_cents: int, vat_cents: int}
     */
    private static function invoiceOf(array $lines, int $shippingExcl, bool $pricesIncl): array
    {
        $rows = array_map(static fn (array $line): array => ['quantity_hundredths' => 100, 'unit_price_cents' => $line[0], 'vat_rate' => $line[1], 'revenue_group' => 'producten'], $lines);
        $rows[] = [
            'quantity_hundredths' => 100,
            'unit_price_cents' => $pricesIncl ? $shippingExcl + Money::vatOf($shippingExcl, WebOrder::SHIPPING_VAT_RATE) : $shippingExcl,
            'vat_rate' => WebOrder::SHIPPING_VAT_RATE,
            'revenue_group' => 'overig',
        ];
        $totals = InvoiceMath::totals($rows, $pricesIncl);

        return ['total_cents' => $totals['total_cents'], 'vat_cents' => $totals['vat_cents']];
    }
}
