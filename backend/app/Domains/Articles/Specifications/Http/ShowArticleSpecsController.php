<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Specifications\SpecValues;
use Illuminate\Http\JsonResponse;

/**
 * The block "Specificaties" of an article: the attributes of its category and one row per article (for an article
 * group the row "Gelijk voor alle varianten" and one row per sub-article).
 */
final class ShowArticleSpecsController
{
    public function __invoke(Article $article, SpecValues $values): JsonResponse
    {
        return new JsonResponse($values->grid($article));
    }
}
