<?php

namespace App\Domains\Webshop;

use App\Domains\Articles\DeliveryRules;
use App\Domains\Webshop\QuoteRequests\QuoteRequests;
use App\Domains\Webshop\ShippingClasses\CartShipping;
use App\Domains\Webshop\ShippingClasses\ClassShipping;

/**
 * A priced cart as the shop API answers it (POST /api/shop/prices, ADR 0045): the lines of ShopPricer with the delivery
 * rules of each article (ADR 0093), whether a business customer may ask a quote for it (ADR 0094) and the
 * shipping-class quote (TAK-0080). The API controller and the cart page this app draws itself (Melding: TAK-0183) both
 * use it, so the page shows exactly what the old storefront received from the API.
 *
 * @phpstan-import-type PricedCart from ShopPricer
 * @phpstan-import-type DeliveryRule from DeliveryRules
 * @phpstan-import-type Quote from ClassShipping
 *
 * @phpstan-type Priced array{cart: PricedCart, rules: array<string, list<DeliveryRule>>, leads?: array<string, array{min: int, max: int}|null>, quote_request: bool, shipping_class: Quote}
 */
final class CartPrices
{
    public function __construct(
        private readonly ShopPricer $pricer,
        private readonly DeliveryTerms $delivery,
        private readonly QuoteRequests $quoteRequests,
        private readonly CartShipping $classShipping,
    ) {}

    /**
     * Prices the lines for a buyer.
     *
     * @param  list<array{code: string, qty: int}>  $wanted  The lines of the cart.
     * @param  Buyer  $buyer  Who orders.
     * @param  string|null  $country  The delivery country (null: not known, the Netherlands).
     * @param  string|null  $postcode  The delivery postcode (Wadden Islands).
     * @return Priced The priced cart, the delivery rules per article id, the quote offer and the shipping-class quote.
     */
    public function priced(array $wanted, Buyer $buyer, ?string $country, ?string $postcode): array
    {
        $cart = $this->pricer->price($wanted, $buyer, inShop: true);
        $terms = $this->delivery->forArticles(array_values(array_unique(array_map(static fn (array $line): string => $line['article_id'], $cart['lines']))));

        return [
            'cart' => $cart,
            'rules' => array_map(static fn (array $term): array => $term['rules'], $terms),
            'leads' => array_map(static fn (array $term): ?array => $term['lead_days'], $terms),
            // Whether the cart may become a quote request (ADR 0094): business, orderable, from the minimum amount.
            'quote_request' => $this->quoteRequests->offered($cart, $buyer),
            // The shipping-class quote (Melding: TAK-0080, ADR 0152); inactive = the shop keeps its own shipping cost.
            'shipping_class' => $this->classShipping->quote($cart['lines'], CartShipping::typeOf($buyer), $cart['totals']['excl_cents'], $country, $postcode),
        ];
    }

    /**
     * The JSON body of the price API.
     *
     * @param  Priced  $priced  The priced cart (priced()).
     * @param  Buyer  $buyer  Who orders.
     * @return array<string, mixed> The body.
     */
    public static function answer(array $priced, Buyer $buyer): array
    {
        $lines = [];
        foreach ($priced['cart']['lines'] as $line) {
            $lines[] = [...$line, 'delivery_rules' => $priced['rules'][$line['article_id']] ?? []];
        }

        return [...$priced['cart'], 'lines' => $lines, 'customer_group' => $buyer->group, 'wholesale' => $buyer->wholesale,
            'quote_request' => $priced['quote_request'], 'shipping_class' => $priced['shipping_class']];
    }
}
