<?php

namespace App\Domains\PriceAgreements\Http;

use App\Domains\Klanten\Customer;
use App\Domains\PriceAgreements\CustomerAgreements;
use App\Domains\Webshop\Promo;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Saves the price group and the custom agreements of a business customer.
 */
final class UpdateCustomerPriceAgreementsController
{
    public function __invoke(UpdateCustomerPriceAgreementsRequest $request, Customer $customer, CustomerAgreements $agreements): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $agreements->save($customer, $request->priceGroupId(), $request->agreements(), $actor->id);
        $customer->refresh();

        return new JsonResponse($agreements->card($customer, Promo::today()));
    }
}
