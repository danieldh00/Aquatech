<?php

namespace App\Domains\Articles\SeriesVariants\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Specs\ArticleSpecReading;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/articles/{article}/documents/variants: what the last reading of the PDFs of a main product says now, without an AI
 * request (Melding: TAK-0639). `variants` is null when its PDFs were never read.
 */
final class ShowSeriesVariantsController
{
    public function __invoke(Article $article, ArticleSpecReading $reading): JsonResponse
    {
        return new JsonResponse(['variants' => $reading->lastVariants($article)], 200, ['Cache-Control' => 'no-store']);
    }
}
