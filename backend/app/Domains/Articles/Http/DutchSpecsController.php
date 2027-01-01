<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Specs\ArticleSpecReading;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/articles/{article}/specs/dutch: the Dutch text for values on the screen that are in another language or spelling
 * (Melding: TAK-0641). Answers proposals; the article itself does not change.
 */
final class DutchSpecsController
{
    public function __invoke(DutchSpecsRequest $request, Article $article, ArticleSpecReading $reading): JsonResponse
    {
        return new JsonResponse($reading->dutch($article, $request->texts()), 200, ['Cache-Control' => 'no-store']);
    }
}
