<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\SubItems\SubItemLinks;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Makes a sub-article a loose article again or moves it to another group (Melding: TAK-0081). The article keeps id,
 * code, stock, prices and history. The answer is the article that was moved.
 */
final class RegroupSubItemController
{
    public function __invoke(RegroupSubItemRequest $request, Article $article, SubItemLinks $links, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = $request->target();
        DB::transaction(function () use ($links, $article, $target, $request): void {
            $links->regroup($article, $target, $request->attributeName(), $request->value());
        });
        $audit->record($target === null ? 'articles.sub_item_detached' : 'articles.sub_item_moved', $actor->id, ['article' => $article->code, 'group' => $target?->code]);

        return $response->make($article->refresh());
    }
}
