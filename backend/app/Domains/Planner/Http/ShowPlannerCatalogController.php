<?php

namespace App\Domains\Planner\Http;

use App\Domains\Planner\PlannerData;
use Illuminate\Http\JsonResponse;

/**
 * Assortment and sale prices for the planner screen (ADR 0077), in the shape of /api/catalog of the old app: the
 * planner then only offers articles the organisation sells, with their prices. Same data the backend calculates with.
 */
final class ShowPlannerCatalogController
{
    public function __invoke(PlannerData $data): JsonResponse
    {
        $catalog = $data->forKernel()['catalog'];

        return new JsonResponse([
            'configured' => false,
            'syncedAt' => null,
            'articles' => (object) $catalog['articles'],
            'assortment' => $catalog['assortment'],
            'unknownCodes' => $catalog['unknownCodes'],
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
