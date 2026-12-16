<?php

namespace App\Domains\PriceAgreements\Http;

use App\Domains\PriceAgreements\PriceGroup;
use App\Domains\PriceAgreements\PriceGroups;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Renames a price group; its rules and customers stay.
 */
final class UpdatePriceGroupController
{
    public function __invoke(PriceGroupRequest $request, PriceGroup $group, PriceGroups $groups): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $groups->rename($group, $request->name(), $actor->id);

        return new JsonResponse($groups->overview());
    }
}
