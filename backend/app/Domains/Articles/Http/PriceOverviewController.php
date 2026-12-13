<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\PriceOverview;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/articles/price-overview: the articles in price mode factor with the price the factor gives.
 */
final class PriceOverviewController
{
    public function __invoke(PriceOverview $overview): JsonResponse
    {
        return new JsonResponse(['data' => $overview->rows()], 200, ['Cache-Control' => 'no-store']);
    }
}
