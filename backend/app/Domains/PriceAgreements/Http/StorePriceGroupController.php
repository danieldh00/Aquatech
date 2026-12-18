<?php

namespace App\Domains\PriceAgreements\Http;

use App\Domains\PriceAgreements\PriceGroups;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Adds a price group (at the end, with no rules: 0% everywhere).
 */
final class StorePriceGroupController
{
    public function __invoke(PriceGroupRequest $request, PriceGroups $groups): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $groups->create($request->name(), $actor->id);

        return new JsonResponse($groups->overview(), 201);
    }
}
