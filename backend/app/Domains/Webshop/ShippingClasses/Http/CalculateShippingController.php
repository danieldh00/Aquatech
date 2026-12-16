<?php

namespace App\Domains\Webshop\ShippingClasses\Http;

use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\ShippingClasses\CartShipping;
use App\Domains\Webshop\ShopPricer;
use Illuminate\Http\JsonResponse;

/**
 * The shipping-class cost for the lines of a quote or a manual order (Melding: TAK-0080, ADR 0152). Nothing is
 * saved: the editor puts the amount on its shipping line, which stays editable. Codes without an article (free
 * text lines, labour) count for nothing; an unknown customer is 404, never silently a private customer.
 */
final class CalculateShippingController
{
    public function __invoke(CalculateShippingRequest $request, ShopPricer $pricer, CustomerDirectory $customers, CartShipping $classShipping): JsonResponse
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
        $wanted = $request->lines();
        $lines = $wanted === [] ? [] : $pricer->price($wanted, $buyer)['lines'];

        return new JsonResponse(['shipping_class' => $classShipping->quote($lines, CartShipping::typeOf($buyer), $request->subtotalExclCents(), null, $request->postcode())]);
    }
}
