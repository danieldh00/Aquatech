<?php

namespace App\Domains\PriceAgreements\Http;

use App\Domains\Klanten\Customer;
use App\Domains\PriceAgreements\CustomerAgreements;
use App\Domains\Webshop\Promo;
use Illuminate\Http\JsonResponse;

/**
 * The Prijsafspraken block of a customer card: price group, the groups to choose from and the custom agreements.
 */
final class ShowCustomerPriceAgreementsController
{
    public function __invoke(Customer $customer, CustomerAgreements $agreements): JsonResponse
    {
        return new JsonResponse($agreements->card($customer, Promo::today()));
    }
}
