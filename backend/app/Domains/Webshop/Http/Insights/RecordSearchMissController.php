<?php

namespace App\Domains\Webshop\Http\Insights;

use App\Domains\Webshop\Insights\SearchMisses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/shop/search-misses: the shop reports a search that found nothing. Only the term goes in; one that may not be
 * stored (looks like personal data) is skipped without an error.
 */
final class RecordSearchMissController
{
    public function __invoke(Request $request, SearchMisses $misses): JsonResponse
    {
        $request->validate(['term' => ['required', 'string', 'max:200']]);
        $misses->record($request->string('term')->toString());

        return new JsonResponse(null, 204);
    }
}
