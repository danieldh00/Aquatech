<?php

namespace App\Domains\PriceAgreements\Http;

use App\Domains\PriceAgreements\PriceGroups;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Saves the whole matrix of Beheer > Prijsafspraken.
 */
final class UpdatePriceGroupRulesController
{
    public function __invoke(UpdatePriceGroupRulesRequest $request, PriceGroups $groups): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $groups->saveRules($request->rulesInput(), $actor->id);

        return new JsonResponse($groups->overview());
    }
}
