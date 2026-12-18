<?php

namespace App\Domains\PriceAgreements\Http;

use App\Domains\Klanten\Customer;
use App\Domains\PriceAgreements\CustomerPriceCheck;
use App\Domains\Webshop\Promo;
use Illuminate\Http\JsonResponse;

/**
 * The check table of the customer card: gross price, customer price, source and margin per article.
 */
final class CheckCustomerPricesController
{
    public function __invoke(CheckCustomerPricesRequest $request, Customer $customer, CustomerPriceCheck $check): JsonResponse
    {
        return new JsonResponse($check->check($customer, $request->codes(), Promo::today()));
    }
}
