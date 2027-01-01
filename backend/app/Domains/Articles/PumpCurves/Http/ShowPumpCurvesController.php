<?php

namespace App\Domains\Articles\PumpCurves\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\PumpCurves\PumpCurves;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/articles/{article}/pump-curves: the measuring points of the article or of its sub-articles.
 */
final class ShowPumpCurvesController
{
    public function __invoke(Article $article, PumpCurves $curves): JsonResponse
    {
        return PumpCurvesResponse::make($article, $curves);
    }
}
