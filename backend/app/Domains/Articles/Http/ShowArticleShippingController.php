<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/articles/{article}/shipping: the shipping data per unit of an article (Melding: TAK-0035).
 */
final class ShowArticleShippingController
{
    public function __invoke(Article $article): JsonResponse
    {
        return new JsonResponse(['data' => ArticleShippingData::of($article)]);
    }
}
