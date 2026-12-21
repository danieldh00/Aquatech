<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\PriceFactors;
use App\Domains\Articles\SubItems\SubItemInheritance;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Adds a sub-article to an article group. It takes over unit, VAT, revenue group, category, kind and price mode of the
 * group and is an ordinary orderable article with its own code, prices and (later) stock. It also gets a copy of the
 * picture and the webshop text of the group (TAK-0159).
 */
final class StoreSubItemController
{
    public function __invoke(StoreSubItemRequest $request, Article $article, PriceFactors $prices, SubItemInheritance $inheritance, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $sub = new Article;
        $sub->forceFill([
            'code' => $request->code(),
            'name' => $request->subName(),
            'unit' => $article->unit,
            'vat_rate' => $article->vat_rate,
            'revenue_group' => $article->revenue_group,
            'category_id' => $article->category_id,
            'main_group_id' => $article->main_group_id,
            'sub_group_id' => $article->sub_group_id,
            'group_id' => $article->id,
            'sub_values' => $request->subValues(),
            'price_mode' => $request->filled('cost_price_cents') ? $article->price_mode : Article::PRICE_FIXED,
            'price_factor' => $article->price_factor,
            'stock_managed' => $article->stock_managed,
            'cost_price_cents' => $request->filled('cost_price_cents') ? $request->integer('cost_price_cents') : null,
            'sale_price_cents' => $request->filled('sale_price_cents') ? $request->integer('sale_price_cents') : null,
            'archived_at' => $article->archived_at,
        ]);
        // The sub-article and its factor price are saved together.
        DB::transaction(function () use ($sub, $prices, $inheritance, $actor, $request, $article): void {
            // Re-read the group under a lock, so two sub-articles added at once keep each other's new values.
            $locked = Article::query()->lockForUpdate()->findOrFail($article->id);
            $locked->options = $request->grownOptions($locked);
            $locked->save();
            $sub->save();
            // Picture and webshop text of the group are copied (TAK-0159).
            $inheritance->apply($article, $sub);
            $prices->reprice($actor->id, 'artikel', [$sub->id], direct: true);
        });

        $audit->record('articles.sub_item_created', $actor->id, ['article' => $sub->code, 'group' => $article->code]);

        // The answer is the group (its card lists the sub-articles); `created_id` names the new sub-article, so the new-article
        // screen never mistakes the group for it (TAK-0323).
        $answer = $response->make($article->refresh(), 201);
        $answer->setData([...(array) $answer->getData(true), 'created_id' => $sub->id]);

        return $answer;
    }
}
