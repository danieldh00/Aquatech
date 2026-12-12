<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\ShopPricer;
use Illuminate\Http\JsonResponse;

/**
 * Prices a cart for a guest or a customer (ADR 0045). An unknown customer is 404, never silently a guest: the shop
 * would otherwise show private prices to a business customer.
 */
final class PriceCartController
{
    public function __invoke(PriceCartRequest $request, ShopPricer $pricer, CustomerDirectory $customers): JsonResponse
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

        return new JsonResponse([...$pricer->price($request->lines(), $buyer), 'customer_group' => $buyer->group, 'wholesale' => $buyer->wholesale]);
    }
}
