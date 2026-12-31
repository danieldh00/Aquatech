<?php

namespace App\Domains\Webshop\Checkout;

use App\Domains\Articles\DeliveryRules;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\CartPrices;
use App\Domains\Webshop\DeliveryTerms;
use App\Domains\Webshop\ShippingClasses\CartShipping;
use App\Domains\Webshop\ShopPricer;

/**
 * The cart of a checkout (Melding: TAK-0181): the wanted lines priced for the buyer (ShopPricer, the same prices the
 * order gets), with per line what shipping needs (weight, base units, the article's own lead time), the delivery
 * methods the delivery rules of the articles rule out with the reason the visitor reads, and the shipping classes of
 * the cart for the delivery address (TAK-0080). Amounts in euros as floats for ShippingQuote and CheckoutTotals, as the
 * old storefront received them from POST /api/shop/prices (api-web-orders.js priceCart and lineFromApi).
 *
 * @phpstan-import-type Priced from CartPrices
 *
 * @phpstan-type CartLine array{article_id: string, code: string, name: string, qty: int, stock_per: int, weight_grams: int|null, vat_rate: int, unit_excl: float, unit_incl: float, line_total: float, line_excl: float|null, enough: bool, pack_problem: string|null, lead_override: array{min: int, max: int}|null}
 * @phpstan-type CartClass array{name: string, total_excl: float, free_from: float|null, free: bool, remaining: float|null, delivery_possible: bool, blocked_reason: string, blocked_articles: list<string>}
 * @phpstan-type CheckoutCart array{lines: list<CartLine>, missing: list<string>, ok: bool, prices_excl: bool, total: float, by_rate: list<array{rate: int, excl: float, vat: float, incl: float}>, blocked: array<string, string>, shipping_class: CartClass|null}
 */
final class CheckoutCarts
{
    public function __construct(
        private readonly ShopPricer $pricer,
        private readonly DeliveryTerms $delivery,
        private readonly CartShipping $classes,
    ) {}

    /**
     * Prices the cart.
     *
     * @param  list<array{code: string, qty: int}>  $wanted  The lines of the cart cookie.
     * @param  Buyer  $buyer  Who orders (prices, threshold of the shipping classes).
     * @param  string|null  $country  The delivery country (null: not known, the Netherlands).
     * @param  string|null  $postcode  The delivery postcode (Wadden Islands).
     * @return CheckoutCart
     */
    public function price(array $wanted, Buyer $buyer, ?string $country, ?string $postcode): array
    {
        $priced = $this->pricer->price($wanted, $buyer, inShop: true);
        $terms = $this->delivery->forArticles(array_values(array_unique(array_map(static fn (array $line): string => $line['article_id'], $priced['lines']))));
        $business = $priced['totals']['prices_excl'];
        $lines = [];
        $ruled = [];
        foreach ($priced['lines'] as $line) {
            $term = $terms[$line['article_id']] ?? null;
            $stockPer = $line['packaging']['factor'] ?? 1;
            $lines[] = [
                'article_id' => $line['article_id'],
                'code' => $line['code'],
                'name' => $line['name'],
                'qty' => $line['qty'],
                'stock_per' => $stockPer,
                'weight_grams' => $line['weight_grams'],
                'vat_rate' => $line['vat_rate'],
                'unit_excl' => $line['unit_excl_cents'] / 100,
                'unit_incl' => $line['unit_incl_cents'] / 100,
                'line_total' => $line['line_incl_cents'] / 100,
                // An amount excl. VAT only for business prices, as the shop's totals then count from excl.
                'line_excl' => $business ? $line['line_excl_cents'] / 100 : null,
                'enough' => $line['enough'],
                'pack_problem' => $line['wholesale']['problem'] ?? null,
                'lead_override' => $term['lead_days'] ?? null,
            ];
            $ruled[] = ['name' => $line['name'], 'qty' => $line['qty'] * $stockPer, 'rules' => $term['rules'] ?? []];
        }
        $class = $this->classes->quote($priced['lines'], CartShipping::typeOf($buyer), $priced['totals']['excl_cents'], $country, $postcode);

        return [
            'lines' => $lines,
            'missing' => $priced['missing'],
            'ok' => $priced['ok'],
            'prices_excl' => $business,
            'total' => $priced['totals']['incl_cents'] / 100,
            'by_rate' => array_map(static fn (array $row): array => ['rate' => $row['rate'], 'excl' => $row['excl_cents'] / 100, 'vat' => $row['vat_cents'] / 100, 'incl' => $row['incl_cents'] / 100], $priced['totals']['by_rate']),
            'blocked' => self::blockedMethods($ruled),
            'shipping_class' => $class['active'] ? [
                'name' => $class['class']['name'] ?? '',
                'total_excl' => $class['total_excl_cents'] / 100,
                'free_from' => $class['free_from_cents'] === null ? null : $class['free_from_cents'] / 100,
                'free' => $class['free'],
                'remaining' => $class['remaining_cents'] === null ? null : $class['remaining_cents'] / 100,
                'delivery_possible' => $class['delivery_possible'],
                'blocked_reason' => (string) $class['blocked_reason'],
                'blocked_articles' => $class['blocked_articles'],
            ] : null,
        ];
    }

    /**
     * The cart in this shape from what the price API answered (CartPrices), as the old storefront mapped the API answer
     * (api-web-orders.js priceCart and lineFromApi): the same lines and totals, the delivery rules per line and the
     * shipping class and, since TAK-0633, the own lead time of an article: the cart and the checkout name the same time.
     * Used by the cart page (Melding: TAK-0183) for the shipping hint.
     *
     * @param  Priced  $priced  The priced cart.
     * @return CheckoutCart
     */
    public static function fromPriced(array $priced): array
    {
        $cart = $priced['cart'];
        $business = $cart['totals']['prices_excl'];
        $lines = [];
        $ruled = [];
        foreach ($cart['lines'] as $line) {
            $stockPer = $line['packaging']['factor'] ?? 1;
            $lines[] = [
                'article_id' => $line['article_id'],
                'code' => $line['code'],
                'name' => $line['name'],
                'qty' => $line['qty'],
                'stock_per' => $stockPer,
                'weight_grams' => $line['weight_grams'],
                'vat_rate' => $line['vat_rate'],
                'unit_excl' => $line['unit_excl_cents'] / 100,
                'unit_incl' => $line['unit_incl_cents'] / 100,
                'line_total' => $line['line_incl_cents'] / 100,
                'line_excl' => $business ? $line['line_excl_cents'] / 100 : null,
                'enough' => $line['enough'],
                'pack_problem' => $line['wholesale']['problem'] ?? null,
                'lead_override' => $priced['leads'][$line['article_id']] ?? null,
            ];
            $ruled[] = ['name' => $line['name'], 'qty' => $line['qty'] * $stockPer, 'rules' => $priced['rules'][$line['article_id']] ?? []];
        }
        $class = $priced['shipping_class'];

        return [
            'lines' => $lines,
            'missing' => $cart['missing'],
            'ok' => $cart['ok'],
            'prices_excl' => $business,
            'total' => $cart['totals']['incl_cents'] / 100,
            'by_rate' => array_map(static fn (array $row): array => ['rate' => $row['rate'], 'excl' => $row['excl_cents'] / 100, 'vat' => $row['vat_cents'] / 100, 'incl' => $row['incl_cents'] / 100], $cart['totals']['by_rate']),
            'blocked' => self::blockedMethods($ruled),
            'shipping_class' => $class['active'] ? [
                'name' => $class['class']['name'] ?? '',
                'total_excl' => $class['total_excl_cents'] / 100,
                'free_from' => $class['free_from_cents'] === null ? null : $class['free_from_cents'] / 100,
                'free' => $class['free'],
                'remaining' => $class['remaining_cents'] === null ? null : $class['remaining_cents'] / 100,
                'delivery_possible' => $class['delivery_possible'],
                'blocked_reason' => (string) $class['blocked_reason'],
                'blocked_articles' => $class['blocked_articles'],
            ] : null,
        ];
    }

    /**
     * The delivery methods the delivery rules of the articles rule out, with the reason for the visitor (the first line
     * that blocks a method names it). A mixed cart goes with the heaviest method a line allows; a line with no allowed
     * method at all blocks every delivery. As delivery-rules.js blockedMethods; DeliveryTerms::blockedMethods gives
     * the same methods without the texts.
     *
     * @param  list<array{name: string, qty: int, rules: list<array{method: string, min_qty: int, max_qty: int|null}>}>  $lines
     * @return array<string, string>
     */
    public static function blockedMethods(array $lines): array
    {
        $blocked = [];
        foreach ($lines as $line) {
            if ($line['rules'] === []) {
                continue;
            }
            $allowed = [];
            foreach ($line['rules'] as $rule) {
                if ($line['qty'] >= $rule['min_qty'] && ($rule['max_qty'] === null || $line['qty'] <= $rule['max_qty'])) {
                    $allowed[$rule['method']] = true;
                }
            }
            if ($allowed === []) {
                foreach (DeliveryRules::METHODS as $method) {
                    $blocked[$method] ??= "\"{$line['name']}\" kan in dit aantal niet worden bezorgd; neem contact met ons op of kies afhalen.";
                }

                continue;
            }
            $heaviest = max(array_map(static fn (string $method): int => (int) array_search($method, DeliveryRules::METHODS, true), array_keys($allowed)));
            foreach (DeliveryRules::METHODS as $rank => $method) {
                if (isset($blocked[$method]) || isset($allowed[$method]) || $rank > $heaviest) {
                    continue;
                }
                $blocked[$method] = "\"{$line['name']}\" kan in dit aantal niet met deze methode worden bezorgd.";
            }
        }

        return $blocked;
    }
}
