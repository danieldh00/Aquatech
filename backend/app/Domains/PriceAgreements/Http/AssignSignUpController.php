<?php

namespace App\Domains\PriceAgreements\Http;

use App\Domains\Klanten\Customer;
use App\Domains\PriceAgreements\PriceAgreementText;
use App\Domains\PriceAgreements\SignUps;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * "Indelen": places an open sign-up in a price group as a business customer and closes the request.
 */
final class AssignSignUpController
{
    public function __invoke(AssignSignUpRequest $request, Customer $customer, SignUps $signUps): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (! $signUps->assign($customer, $request->priceGroupId(), $actor->id)) {
            return new JsonResponse(['message' => PriceAgreementText::get('sign_up_closed'), 'code' => 'sign_up_closed'], 409);
        }

        return new JsonResponse(['data' => $signUps->open()]);
    }
}
