<?php

namespace App\Domains\PriceAgreements\Http;

use App\Domains\PriceAgreements\PriceGroups;
use Illuminate\Http\JsonResponse;

/**
 * Beheer > Prijsafspraken: the price groups with their number of customers and the rules of the matrix. Category
 * names come from the articles API.
 */
final class ShowPriceAgreementsController
{
    public function __invoke(PriceGroups $groups): JsonResponse
    {
        return new JsonResponse($groups->overview());
    }
}
