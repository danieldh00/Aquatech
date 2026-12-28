<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Articles\ArticleDirectory;
use Illuminate\Http\JsonResponse;

/**
 * The webshop terms of one article; an article without terms is not in the shop.
 */
final class ShowArticleTermsController
{
    public function __invoke(string $article, ArticleDirectory $articles): JsonResponse
    {
        if (! $articles->exists($article)) {
            return new JsonResponse(['message' => __('webshop.article_not_found'), 'code' => 'not_found'], 404);
        }

        return new JsonResponse(ArticleTermsData::make($article, ArticleTermsData::find($article), $articles->groupOf($article)));
    }
}
