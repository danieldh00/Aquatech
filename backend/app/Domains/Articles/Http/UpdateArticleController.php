<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleCostHistory;
use App\Domains\Articles\PriceFactors;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Changes an article. Sub-articles of a group follow its unit, VAT, revenue group and category. With price mode
 * `factor` the sale price follows a new cost price or factor at once.
 */
final class UpdateArticleController
{
    /** Fields a sub-article takes over from its group. */
    private const array INHERITED = ['unit', 'vat_rate', 'revenue_group', 'category_id'];

    public function __invoke(UpdateArticleRequest $request, Article $article, PriceFactors $prices, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        // The new sale prices are written in the same transaction: an article is never saved with a price of the old factor.
        DB::transaction(function () use ($request, $article, $prices, $actor): void {
            $oldCost = $article->cost_price_cents;
            $article->fill(ArticleFields::values($request, $article->is_group))->save();
            if (! $article->is_group) {
                ArticleCostHistory::note($article->id, $oldCost, $article->cost_price_cents, 'artikel', $actor->id);
            }
            if ($article->is_group) {
                $inherited = [];
                foreach (self::INHERITED as $field) {
                    $inherited[$field] = $article->getAttribute($field);
                }
                Article::query()->where('group_id', $article->id)->update($inherited);
            }
            $ids = [$article->id];
            if ($article->is_group) {
                $ids = [];
                foreach (Article::query()->where('group_id', $article->id)->get(['id']) as $subItem) {
                    $ids[] = $subItem->id;
                }
            }
            $prices->reprice($actor->id, 'artikel', $ids);
        });

        $audit->record('articles.updated', $actor->id, ['article' => $article->code]);

        return $response->make($article->refresh());
    }
}
