<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\StockCounts\StockCounts;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/stock-counts/locations: the locations to choose for a new interim count, with how many articles would be on
 * its list ('' = without a location).
 */
final class ListCountLocationsController
{
    public function __invoke(StockCounts $counts): JsonResponse
    {
        return new JsonResponse(['data' => $counts->locations()]);
    }
}
