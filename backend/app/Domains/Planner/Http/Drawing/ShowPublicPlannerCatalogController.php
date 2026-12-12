<?php

namespace App\Domains\Planner\Http\Drawing;

use App\Domains\Planner\PlannerData;
use App\Domains\Settings\Modules;
use Illuminate\Http\JsonResponse;

/**
 * Assortment and sale prices for the planner without an account (price indication), only while drawings can be
 * submitted. Same data as /api/catalog: articles the organisation sells, with their consumer prices.
 */
final class ShowPublicPlannerCatalogController
{
    public function __invoke(Modules $modules, PlannerData $data): JsonResponse
    {
        if (! $modules->isOn('tekening-indienen')) {
            return new JsonResponse(['enabled' => false], 200, ['Cache-Control' => 'no-store']);
        }
        $catalog = $data->forKernel()['catalog'];

        return new JsonResponse([
            'enabled' => true,
            'configured' => false,
            'syncedAt' => null,
            'articles' => (object) $catalog['articles'],
            'assortment' => $catalog['assortment'],
            'unknownCodes' => 0,
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
