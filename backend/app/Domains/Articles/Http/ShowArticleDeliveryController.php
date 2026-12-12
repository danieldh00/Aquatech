<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/articles/{article}/delivery: the own delivery rules and lead time of an article (ADR 0093).
 */
final class ShowArticleDeliveryController
{
    public function __invoke(Article $article): JsonResponse
    {
        return new JsonResponse(['data' => ArticleDeliveryData::of($article)]);
    }
}
