<?php

namespace App\Domains\PriceAgreements\Http;

use App\Domains\PriceAgreements\PriceAgreementText;
use App\Domains\PriceAgreements\PriceGroups;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Saves the whole matrix of Beheer > Prijsafspraken; 409 `changed` when somebody else changed it after the page loaded.
 */
final class UpdatePriceGroupRulesController
{
    public function __invoke(UpdatePriceGroupRulesRequest $request, PriceGroups $groups): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (! $groups->saveRules($request->rulesInput(), $request->version(), $actor->id)) {
            return new JsonResponse(['message' => PriceAgreementText::get('changed'), 'code' => 'changed'], 409);
        }

        return new JsonResponse($groups->overview());
    }
}
