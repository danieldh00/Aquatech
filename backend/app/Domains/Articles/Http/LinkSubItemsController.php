<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\SubItems\SubItemLinks;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Puts articles under an existing article group as sub-articles, after the ones it has (Melding: TAK-0081), also when they come
 * from another group (Melding: TAK-0647). Id,
 * code, stock, prices and history of the articles stay as they are.
 */
final class LinkSubItemsController
{
    public function __invoke(LinkSubItemsRequest $request, Article $article, SubItemLinks $links, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $articles = $request->articles();
        $codes = $links->movedCodes($articles);
        DB::transaction(function () use ($links, $article, $articles, $request): void {
            $links->lock($articles, $article, $request->attributeName(), $request->values());
            $links->attach($article, $articles, $request->attributeName(), $request->values());
        });
        $audit->record('articles.sub_items_linked', $actor->id, ['group' => $article->code, 'articles' => count($articles), ...$codes]);

        return $response->make($article->refresh());
    }
}
