<?php

namespace App\Domains\PriceAgreements\Http;

use App\Domains\PriceAgreements\PriceGroup;
use App\Domains\PriceAgreements\SignUps;
use Illuminate\Http\JsonResponse;

/**
 * Klanten > Nieuwe aanmeldingen: open business sign-ups and the price groups to choose from.
 */
final class ListSignUpsController
{
    public function __invoke(SignUps $signUps): JsonResponse
    {
        $groups = [];
        foreach (PriceGroup::query()->select(['id', 'name'])->orderBy('sort')->orderBy('name')->get() as $group) {
            $groups[] = ['id' => $group->id, 'name' => $group->name];
        }

        return new JsonResponse(['data' => $signUps->open(), 'groups' => $groups]);
    }
}
