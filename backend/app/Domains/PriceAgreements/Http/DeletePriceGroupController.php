<?php

namespace App\Domains\PriceAgreements\Http;

use App\Domains\PriceAgreements\PriceGroup;
use App\Domains\PriceAgreements\PriceGroups;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Deletes a price group. Its customers move to the chosen group (or to no group); its rules go with it.
 */
final class DeletePriceGroupController
{
    public function __invoke(DeletePriceGroupRequest $request, PriceGroup $group, PriceGroups $groups): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $groups->delete($group, $request->moveTo(), $actor->id);

        return new JsonResponse($groups->overview());
    }
}
