<?php

namespace App\Domains\Webshop\Checkout;

use App\Domains\Klanten\VatNumber;
use App\Domains\Webshop\Orders\ManualOrders;
use App\Domains\Webshop\Orders\VatShift;

/**
 * The totals of a checkout with one shipping option (Melding: TAK-0181): the lines, the shipping cost incl. and excl.
 * VAT, whether the VAT is shifted to the buyer (a business account delivering to another EU country with its approved
 * VAT number) and the totals per VAT rate. The amounts come from ManualOrders::totals, the calculation the order itself
 * gets (Melding: TAK-0546), so the total the visitor confirms is always the total that is charged. The API decides the
 * VAT shift again when the order is placed (VatShift).
 *
 * @phpstan-import-type CheckoutCart from CheckoutCarts
 * @phpstan-import-type CartLine from CheckoutCarts
 * @phpstan-import-type Option from ShippingQuote
 *
 * @phpstan-type RateRow array{rate: int, excl: float, vat: float, incl: float}
 * @phpstan-type Summary array{lines: list<CartLine>, shipping: array{price: float, price_excl: float, vat_rate: int}, shifted: bool, other_number: bool, total: float, by_rate: list<RateRow>}
 */
final class CheckoutTotals
{
    /**
     * The totals for this option.
     *
     * @param  CheckoutCart  $cart  The priced cart.
     * @param  Option  $option  The shipping option.
     * @param  bool  $business  Whether the buyer is a business customer (prices excl. VAT).
     * @param  string  $country  The delivery country.
     * @param  string  $vatNumber  The VAT number typed at checkout (normalised).
     * @param  string  $approvedVatNumber  The approved VAT number of the business account ('' for anyone else).
     * @return Summary
     */
    public static function of(array $cart, array $option, bool $business, string $country, string $vatNumber, string $approvedVatNumber): array
    {
        $possible = $business && VatShift::fits($vatNumber, $country, $option['method']);
        $shifted = $possible && $approvedVatNumber !== '' && $vatNumber === $approvedVatNumber;
        $lines = $cart['lines'];
        if ($shifted) {
            $lines = array_map(static fn (array $line): array => [...$line, 'vat_rate' => 0, 'unit_incl' => $line['unit_excl'], 'line_total' => $line['line_excl'] ?? $line['line_total']], $lines);
        }
        // The price of the settings includes VAT: a private customer pays exactly that, a business customer the amount excl.
        // VAT with the VAT over the whole order (Melding: TAK-0567).
        $shippingExcl = ShippingQuote::exclCents($option['price']);
        $shippingVat = $shifted ? 0 : self::cents($option['price']) - $shippingExcl;
        $totals = ManualOrders::totals(
            array_map(static fn (array $line): array => ['vat_rate' => $line['vat_rate'], 'line_excl_cents' => self::cents($line['line_excl'] ?? 0.0), 'line_incl_cents' => self::cents($line['line_total'])], $lines),
            $business, $shippingExcl, $shifted, $shippingVat,
        );

        return [
            'lines' => $lines,
            'shipping' => ['price' => ($shippingExcl + $shippingVat) / 100, 'price_excl' => $shippingExcl / 100, 'vat_rate' => $shifted ? 0 : ShippingQuote::VAT_RATE],
            'shifted' => $shifted,
            // Shifting could, but not with this number: the visitor gets an explanation at the total.
            'other_number' => ! $shifted && $possible,
            'total' => $totals['incl_cents'] / 100,
            'by_rate' => array_map(static fn (array $row): array => ['rate' => $row['rate'], 'excl' => $row['excl_cents'] / 100, 'vat' => $row['vat_cents'] / 100, 'incl' => ($row['excl_cents'] + $row['vat_cents']) / 100], $totals['by_rate']),
        ];
    }

    /** Euros of the cart as whole cents. */
    private static function cents(float $euros): int
    {
        return (int) round($euros * 100);
    }

    /**
     * The VAT number of the form as the shop compares it: capitals without spaces, dots and dashes.
     */
    public static function normalizeVat(string $raw): string
    {
        return VatNumber::normalize($raw);
    }
}
