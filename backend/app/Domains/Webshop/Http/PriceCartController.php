<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\DeliveryTerms;
use App\Domains\Webshop\ShopPricer;
use Illuminate\Http\JsonResponse;

/**
 * Prices a cart for a guest or a customer (ADR 0045). An unknown customer is 404, never silently a guest: the shop
 * would otherwise show private prices to a business customer. Every line carries the delivery rules that apply to its
 * article (ADR 0083), so the shop can offer only the delivery methods the cart allows.
 */
final class PriceCartController
{
    public function __invoke(PriceCartRequest $request, ShopPricer $pricer, CustomerDirectory $customers, DeliveryTerms $delivery): JsonResponse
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

        return new JsonResponse([...$cart, 'lines' => $lines, 'customer_group' => $buyer->group, 'wholesale' => $buyer->wholesale]);
    }
}
