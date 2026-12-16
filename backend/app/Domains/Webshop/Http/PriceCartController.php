<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\DeliveryTerms;
use App\Domains\Webshop\QuoteRequests\QuoteRequests;
use App\Domains\Webshop\ShippingClasses\CartShipping;
use App\Domains\Webshop\ShopPricer;
use Illuminate\Http\JsonResponse;

/**
 * Prices a cart for a guest or a customer (ADR 0045). An unknown customer is 404, never silently a guest: the shop
 * would otherwise show private prices to a business customer. Every line carries the delivery rules that apply to its
 * article (ADR 0093), so the shop can offer only the delivery methods the cart allows. `quote_request` says whether a
 * business customer may ask a quote for this cart (ADR 0094). `shipping_class` is the shipping cost from the shipping
 * classes of the cart (TAK-0080), for the shop to show; inactive = the shop keeps its own shipping cost.
 */
final class PriceCartController
{
    public function __invoke(PriceCartRequest $request, ShopPricer $pricer, CustomerDirectory $customers, DeliveryTerms $delivery, QuoteRequests $quoteRequests, CartShipping $classShipping): JsonResponse
    {
        $buyer = Buyer::guest();
        $customerId = $request->customerId();
        if ($customerId !== null) {
            $profile = $customers->pricingProfile($customerId);
            if ($profile === null) {
                return new JsonResponse(['message' => __('webshop.customer_not_found'), 'code' => 'customer_not_found'], 404);
            }
            $buyer = Buyer::fromProfile($profile);
        }

        $cart = $pricer->price($request->lines(), $buyer);
        $terms = $delivery->forArticles(array_values(array_unique(array_map(static fn (array $line): string => $line['article_id'], $cart['lines']))));
        $lines = [];
        foreach ($cart['lines'] as $line) {
            $lines[] = [...$line, 'delivery_rules' => $terms[$line['article_id']]['rules'] ?? []];
        }

        return new JsonResponse([...$cart, 'lines' => $lines, 'customer_group' => $buyer->group, 'wholesale' => $buyer->wholesale,
            // Whether the cart may become a quote request (ADR 0094): business, orderable, from the minimum amount.
            'quote_request' => $quoteRequests->offered($cart, $buyer),
            // The shipping-class quote (Melding: TAK-0080, ADR 0152); inactive = the shop keeps its own shipping cost.
            'shipping_class' => $classShipping->quote($cart['lines'], CartShipping::typeOf($buyer), $cart['totals']['excl_cents'], $request->country(), $request->postcode())]);
    }
}
