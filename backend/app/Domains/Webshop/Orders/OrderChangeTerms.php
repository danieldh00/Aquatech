<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\Checkout\CheckoutCarts;
use App\Domains\Webshop\Checkout\ShippingQuote;
use App\Domains\Webshop\DeliveryTerms;
use App\Domains\Webshop\ShippingClasses\CartShipping;
use App\Domains\Webshop\ShippingSettings;
use App\Domains\Webshop\ShopPricer;
use App\Domains\Webshop\StockAvailability;
use App\Support\Money;

/**
 * The checkout rules for an order that is changed afterwards (Melding: TAK-0529): the price that goes with the new
 * quantity, what a customer may order (stock, minimum, pack size) and the shipping cost of what the order becomes. The
 * OrderEditor decides when each rule counts; this class only looks things up and calculates.
 *
 * @phpstan-import-type PricedLine from ShopPricer
 *
 * @phpstan-type ChangeLine array{article_id: string|null, code: string, base_code: string, name: string, qty: int, stock_per: int, vat_rate: int, line_excl_cents: int, line_incl_cents: int}
 * @phpstan-type Delivery array{possible: bool, excl_cents: int|null, vat_cents: int}
 */
final class OrderChangeTerms
{
    public function __construct(
        private readonly ShopPricer $pricer,
        private readonly StockAvailability $stock,
        private readonly DeliveryTerms $delivery,
        private readonly CartShipping $classes,
        private readonly ShippingSettings $shipping,
        private readonly CustomerDirectory $customers,
    ) {}

    /** Who buys this order, with today's price profile; an order without a customer card counts as a guest. */
    public function buyerOf(WebOrder $order): Buyer
    {
        $profile = $order->customer_id === null ? null : $this->customers->pricingProfile($order->customer_id);

        return $profile === null ? Buyer::guest() : Buyer::fromProfile($profile);
    }

    /**
     * What this buyer pays today for these codes at these quantities; a code that is no longer for sale is left out.
     *
     * @param  array<string, int>  $quantities  the whole quantity of the order per code
     * @return array<string, PricedLine>
     */
    public function price(array $quantities, Buyer $buyer): array
    {
        $wanted = [];
        foreach ($quantities as $code => $qty) {
            $wanted[] = ['code' => (string) $code, 'qty' => $qty];
        }
        $priced = [];
        foreach (array_chunk($wanted, ShopPricer::MAX_LINES) as $part) {
            foreach ($this->pricer->price($part, $buyer)['lines'] as $line) {
                $priced[$line['code']] = $line;
            }
        }

        return $priced;
    }

    /**
     * Refuses what the checkout refuses too: a quantity that does not fit the wholesale terms, or more than there is in stock.
     * The caller frees what the order holds first, so the free stock includes it.
     *
     * @param  array<string, PricedLine>  $priced  the changed codes, priced at the whole quantity of the order
     * @param  array<string, int>  $open  per article the quantity still to ship after the change, in the base unit
     * @param  list<string>  $raised  the codes the customer orders more of
     *
     * @throws OrderRefused
     */
    public function guard(array $priced, array $open, array $raised): void
    {
        // What the shop shows as "Niet leverbaar" cannot be added, whatever the stock says.
        $more = array_values(array_filter($priced, static fn (int|string $code): bool => in_array((string) $code, $raised, true), ARRAY_FILTER_USE_KEY));
        $gone = $this->pricer->undeliverable($more);
        $articles = [];
        foreach ($priced as $code => $line) {
            if (in_array($line['code'], $gone, true)) {
                throw new OrderRefused(409, 'not_enough_stock', ['article' => $line['name']]);
            }
            $problem = $line['wholesale']['problem'] ?? null;
            if ($problem !== null) {
                throw new OrderRefused(409, 'quantity_terms', ['article' => $line['name'], 'reason' => $problem]);
            }
            // Without a known stock the shop sells the article as well.
            if ($line['available'] !== null && in_array((string) $code, $raised, true)) {
                $articles[$line['article_id']] = $line['name'];
            }
        }
        $free = $this->stock->available(array_map('strval', array_keys($articles)));
        foreach ($articles as $id => $name) {
            if (($open[$id] ?? 0) > max(0, $free[$id] ?? 0)) {
                throw new OrderRefused(409, 'not_enough_stock', ['article' => $name]);
            }
        }
    }

    /**
     * Whether these lines can be delivered with the method of the order, and what that costs excl. VAT, with its VAT. A method without
     * a rate for these lines (switched off meanwhile, another country) gives no amount.
     *
     * @param  list<ChangeLine>  $lines
     * @param  array<string, PricedLine>  $priced  for the weight and the VAT rate, which an order line does not keep
     * @return Delivery
     */
    public function delivery(WebOrder $order, array $lines, array $priced, Buyer $buyer): array
    {
        $lines = array_values(array_filter($lines, static fn (array $line): bool => $line['article_id'] !== null));
        if ($order->shipping_method === 'ophalen' || $lines === []) {
            return self::noAmount(true);
        }
        $country = $order->address['country'] ?? CartShipping::COUNTRY;
        $terms = $this->delivery->forArticles(array_values(array_unique(array_map(static fn (array $line): string => (string) $line['article_id'], $lines))));
        $cart = [];
        $ruled = [];
        $forClass = [];
        $amounts = [];
        foreach ($lines as $line) {
            $id = (string) $line['article_id'];
            $known = $priced[$line['code']] ?? null;
            // With the VAT shifted the order has rate 0; the thresholds of the shop count incl. VAT.
            $rate = $order->vat_shifted ? ($known['vat_rate'] ?? ShippingQuote::VAT_RATE) : $line['vat_rate'];
            $incl = $order->vat_shifted ? Money::incl($line['line_excl_cents'], $rate) : $line['line_incl_cents'];
            $amounts[] = ['vat_rate' => $rate, 'line_excl_cents' => $line['line_excl_cents'], 'line_incl_cents' => $incl];
            $cart[] = [
                'article_id' => $id, 'code' => $line['code'], 'name' => $line['name'], 'qty' => $line['qty'], 'stock_per' => $line['stock_per'],
                'weight_grams' => $known['weight_grams'] ?? null, 'vat_rate' => $rate, 'unit_excl' => 0.0, 'unit_incl' => 0.0, 'line_total' => $incl / 100,
                'line_excl' => null, 'enough' => true, 'pack_problem' => null, 'lead_override' => null,
            ];
            $ruled[] = ['name' => $line['name'], 'qty' => $line['qty'] * $line['stock_per'], 'rules' => $terms[$id]['rules'] ?? []];
            $pack = $line['code'] === $line['base_code'] ? '' : ShopPricer::split($line['code'])[1];
            $forClass[] = ['article_id' => $id, 'name' => $line['name'], 'qty' => $line['qty'], 'packaging' => $pack === '' ? null : ['code' => $pack, 'factor' => $line['stock_per']]];
        }
        $blocked = CheckoutCarts::blockedMethods($ruled);
        $totals = ManualOrders::totals($amounts, $order->prices_excl, 0, false);
        $class = $this->classes->quote($forClass, CartShipping::typeOf($buyer), $totals['excl_cents'], $country, $order->address['postcode'] ?? null);
        if (isset($blocked[$order->shipping_method]) || ($class['active'] && ! $class['delivery_possible'])) {
            return self::noAmount(false);
        }
        if ($class['active']) {
            return ['possible' => true, 'excl_cents' => $class['total_excl_cents'], 'vat_cents' => Money::vatOf($class['total_excl_cents'], ShippingQuote::VAT_RATE)];
        }
        $quote = ShippingQuote::quote([
            'lines' => $cart, 'missing' => [], 'ok' => true, 'prices_excl' => $order->prices_excl, 'total' => $totals['incl_cents'] / 100,
            'by_rate' => [], 'blocked' => $blocked, 'shipping_class' => null,
        ], $this->shipping->config(), $country);
        foreach ($quote['options'] as $option) {
            if ($option['method'] === $order->shipping_method) {
                if (! $option['available']) {
                    return self::noAmount(false);
                }
                $excl = ShippingQuote::exclCents($option['price']);

                return ['possible' => true, 'excl_cents' => $excl, 'vat_cents' => $order->prices_excl ? Money::vatOf($excl, ShippingQuote::VAT_RATE) : (int) round($option['price'] * 100) - $excl];
            }
        }

        return self::noAmount(true);
    }

    /** @return Delivery */
    private static function noAmount(bool $possible): array
    {
        return ['possible' => $possible, 'excl_cents' => null, 'vat_cents' => 0];
    }
}
