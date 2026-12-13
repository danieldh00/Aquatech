<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use Illuminate\Http\JsonResponse;

/**
 * The articles that "fit with" this article, in the order the person chose.
 */
final class ShowRelatedController
{
    public function __invoke(Article $article, RelatedResponse $response): JsonResponse
    {
        return $response->make($article);
    }
}
