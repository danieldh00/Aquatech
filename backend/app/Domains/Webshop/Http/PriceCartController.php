<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\CartPrices;
use Illuminate\Http\JsonResponse;

/**
 * Prices a cart for a guest or a customer (ADR 0045). An unknown customer is 404, never silently a guest: the shop
 * would otherwise show private prices to a business customer. Every line carries the delivery rules that apply to its
 * article (ADR 0093), so the shop can offer only the delivery methods the cart allows. `quote_request` says whether a
 * business customer may ask a quote for this cart (ADR 0094). `shipping_class` is the shipping cost from the shipping
 * classes of the cart (TAK-0080): the shop shows it, the API charges it when the order is placed.
 */
final class PriceCartController
{
    public function __invoke(PriceCartRequest $request, CustomerDirectory $customers, CartPrices $prices): JsonResponse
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

        return new JsonResponse(CartPrices::answer($prices->priced($request->lines(), $buyer, $request->country(), $request->postcode()), $buyer));
    }
}
