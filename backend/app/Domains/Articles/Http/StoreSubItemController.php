<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\SubItems\NewSubItem;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Adds a sub-article to an article group. It takes over unit, VAT, revenue group, category, kind and price mode of the
 * group and is an ordinary orderable article with its own code, prices and (later) stock. It also gets a copy of the
 * webshop text of the group (TAK-0159).
 */
final class StoreSubItemController
{
    public function __invoke(StoreSubItemRequest $request, Article $article, NewSubItem $items, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $sub = $items->create($article, [
            'code' => $request->code(),
            'name' => $request->subName(),
            'sub_values' => $request->subValues(),
            'cost_price_cents' => $request->filled('cost_price_cents') ? $request->integer('cost_price_cents') : null,
            'sale_price_cents' => $request->filled('sale_price_cents') ? $request->integer('sale_price_cents') : null,
        ], $request->grownOptions(...), $actor->id);

        $audit->record('articles.sub_item_created', $actor->id, ['article' => $sub->code, 'group' => $article->code]);

        // The answer is the group (its card lists the sub-articles); `created_id` names the new sub-article, so the new-article
        // screen never mistakes the group for it (TAK-0323).
        $answer = $response->make($article->refresh(), 201);
        $answer->setData([...(array) $answer->getData(true), 'created_id' => $sub->id]);

        return $answer;
    }
}
