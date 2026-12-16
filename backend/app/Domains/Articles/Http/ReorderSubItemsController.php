<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\SubItems\SubItemLinks;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Saves the order of the sub-articles of a group (Melding: TAK-0081). This is the order in the article list and in the
 * variant list of the webshop.
 */
final class ReorderSubItemsController
{
    public function __invoke(ReorderSubItemsRequest $request, Article $article, SubItemLinks $links, ArticleResponse $response): JsonResponse
    {
        DB::transaction(function () use ($links, $article, $request): void {
            $links->reorder($article, $request->ids());
        });

        return $response->make($article->refresh());
    }
}
