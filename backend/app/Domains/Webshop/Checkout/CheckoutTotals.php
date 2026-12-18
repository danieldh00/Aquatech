<?php

namespace App\Domains\Webshop\Checkout;

use App\Domains\Klanten\VatNumber;
use App\Domains\Webshop\Orders\VatShift;

/**
 * The totals of a checkout with one shipping option (Melding: TAK-0181): the lines, the shipping cost incl. and excl.
 * VAT, whether the VAT is shifted to the buyer (a business account delivering to another EU country with its approved
 * VAT number) and the totals per VAT rate. A port of the old storefront (web-orders.js orderTotals and totalsOf, vat.js
 * vatShifted and vatShiftPossible), with the same rounding, so the total the visitor confirms at checkout is the total
 * this check compares with. The API decides the VAT shift again when the order is placed (VatShift).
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
        $shippingExcl = ShippingQuote::round2($option['price'] / (1 + ShippingQuote::VAT_RATE / 100));
        $shippingRate = $shifted ? 0 : ShippingQuote::VAT_RATE;
        $rows = array_map(static fn (array $line): array => ['rate' => $line['vat_rate'], 'total' => $line['line_total'], 'excl' => $line['line_excl']], $lines);
        if ($option['price'] > 0) {
            $rows[] = $business
                ? ['rate' => $shippingRate, 'excl' => $shippingExcl, 'total' => $shifted ? $shippingExcl : ShippingQuote::round2($shippingExcl * (1 + $shippingRate / 100))]
                : ['rate' => $shippingRate, 'excl' => null, 'total' => $option['price']];
        }
        $totals = self::totalsOf($rows);

        return [
            'lines' => $lines,
            'shipping' => ['price' => $shifted ? $shippingExcl : $option['price'], 'price_excl' => $shippingExcl, 'vat_rate' => $shippingRate],
            'shifted' => $shifted,
            // Shifting could, but not with this number: the visitor gets an explanation at the total.
            'other_number' => ! $shifted && $possible,
            'total' => $totals['total'],
            'by_rate' => $totals['by_rate'],
        ];
    }

    /**
     * The VAT number of the form as the shop compares it: capitals without spaces, dots and dashes.
     */
    public static function normalizeVat(string $raw): string
    {
        return VatNumber::normalize($raw);
    }

    /**
     * The total incl. VAT and per VAT rate the amount excl., the VAT and incl. A rate whose every line has an amount
     * excl. VAT (business prices) counts from excl., otherwise from incl.
     *
     * @param  list<array{rate: int, total: float, excl: float|null}>  $rows
     * @return array{total: float, by_rate: list<RateRow>}
     */
    public static function totalsOf(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $group = $groups[$row['rate']] ?? ['incl' => 0.0, 'excl' => 0.0, 'known' => true];
            $group['incl'] = ShippingQuote::round2($group['incl'] + $row['total']);
            if ($row['excl'] === null) {
                $group['known'] = false;
            } else {
                $group['excl'] = ShippingQuote::round2($group['excl'] + $row['excl']);
            }
            $groups[$row['rate']] = $group;
        }
        krsort($groups);
        $byRate = [];
        $total = 0.0;
        foreach ($groups as $rate => $group) {
            if ($group['known']) {
                $vat = ShippingQuote::round2($group['excl'] * $rate / 100);
                $row = ['rate' => $rate, 'excl' => $group['excl'], 'vat' => $vat, 'incl' => ShippingQuote::round2($group['excl'] + $vat)];
            } else {
                $vat = ShippingQuote::round2($group['incl'] - $group['incl'] / (1 + $rate / 100));
                $row = ['rate' => $rate, 'excl' => ShippingQuote::round2($group['incl'] - $vat), 'vat' => $vat, 'incl' => $group['incl']];
            }
            $byRate[] = $row;
            $total += $row['incl'];
        }

        return ['total' => ShippingQuote::round2($total), 'by_rate' => $byRate];
    }
}
