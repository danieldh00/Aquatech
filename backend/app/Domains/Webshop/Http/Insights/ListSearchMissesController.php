<?php

namespace App\Domains\Webshop\Http\Insights;

use App\Domains\Webshop\Insights\SearchMisses;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/webshop/search-misses: the search terms without a result, the most searched first (right beheer).
 */
final class ListSearchMissesController
{
    public function __invoke(SearchMisses $misses): JsonResponse
    {
        return new JsonResponse(['items' => $misses->list(), 'max_age_days' => SearchMisses::MAX_AGE_DAYS], 200, ['Cache-Control' => 'no-store']);
    }
}
