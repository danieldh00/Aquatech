<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use Illuminate\Http\JsonResponse;

/**
 * One article with everything that hangs on it.
 */
final class ShowArticleController
{
    public function __invoke(Article $article, ArticleResponse $response): JsonResponse
    {
        return $response->make($article);
    }
}
