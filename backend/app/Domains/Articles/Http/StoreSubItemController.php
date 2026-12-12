<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\PriceFactors;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Adds a sub-article to an article group. It takes over unit, VAT, revenue group, category, kind and price mode of the
 * group and is an ordinary orderable article with its own code, prices and (later) stock.
 */
final class StoreSubItemController
{
    public function __invoke(StoreSubItemRequest $request, Article $article, PriceFactors $prices, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $group = $article;

        $sub = new Article;
        $sub->forceFill([
            'code' => $request->code(),
            'name' => $request->subName(),
            'unit' => $group->unit,
            'vat_rate' => $group->vat_rate,
            'revenue_group' => $group->revenue_group,
            'category_id' => $group->category_id,
            'main_group_id' => $group->main_group_id,
            'sub_group_id' => $group->sub_group_id,
            'group_id' => $group->id,
            'sub_values' => $request->subValues(),
            'price_mode' => $request->filled('cost_price_cents') ? $group->price_mode : Article::PRICE_FIXED,
            'price_factor' => $group->price_factor,
            'stock_managed' => $group->stock_managed,
            'cost_price_cents' => $request->filled('cost_price_cents') ? $request->integer('cost_price_cents') : null,
            'sale_price_cents' => $request->filled('sale_price_cents') ? $request->integer('sale_price_cents') : null,
            'archived_at' => $group->archived_at,
        ]);
        // The sub-article and its factor price are saved together.
        DB::transaction(function () use ($sub, $prices, $actor): void {
            $sub->save();
            $prices->reprice($actor->id, 'artikel', [$sub->id]);
        });

        $audit->record('articles.sub_item_created', $actor->id, ['article' => $sub->code, 'group' => $group->code]);

        return $response->make($group->refresh(), 201);
    }
}
