<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleCostHistory;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Composition\CompositionInput;
use App\Domains\Articles\Composition\Compositions;
use App\Domains\Articles\PriceFactors;
use App\Domains\Audit\AuditLog;
use App\Domains\Stock\PhaseOut;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Changes an article. Sub-articles of a group follow its unit, VAT, revenue group and category. With price mode
 * `factor` the sale price follows a new cost price or factor at once. 409 `changed` when a price or the weight is no longer
 * what the page loaded.
 */
final class UpdateArticleController
{
    /** Fields a sub-article takes over from its group. */
    private const array INHERITED = ['unit', 'vat_rate', 'revenue_group', 'category_id'];

    public function __invoke(UpdateArticleRequest $request, Article $article, PriceFactors $prices, Compositions $compositions, PhaseOut $phaseOut, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        // A new sale price from a chosen factor is written in the same transaction: never saved with a price of the old factor.
        DB::transaction(function () use ($request, $article, $prices, $compositions, $phaseOut, $actor): void {
            // Read again under the locks (first the compositions, then the article), so nobody changes a price in between.
            $compositions->lock();
            Article::query()->select('id')->whereKey($article->id)->lockForUpdate()->first();
            $article->refresh();
            if ($request->isStale($article)) {
                throw new HttpResponseException(new JsonResponse(['message' => ArticleText::get('changed'), 'code' => 'changed'], 409));
            }
            $oldCost = $article->cost_price_cents;
            $article->fill(ArticleFields::values($request, $article->is_group, $article->id));
            // A price mode or own factor chosen here, or an article that has or gets no price of its own (a new one), is a
            // direct choice: the price follows now. The draft of a new article has a price already, but the form sends none
            // (Melding: TAK-0525). A changed purchase price or a group change only gives a proposal (TAK-0165).
            $priceChosen = ! $article->is_group && ($article->isDirty(['price_mode', 'price_factor']) || $article->getOriginal('sale_price_cents') === null || $article->sale_price_cents === null);
            // The parts first: the database gives a composed product the cost price of its parts, and an article that stops
            // being one keeps the cost price typed here (Melding: TAK-0373).
            $parts = CompositionInput::parts($request);
            if ($parts !== null && ! $article->is_group && ArticleFields::mayPrice($request)) {
                $compositions->save($article, $parts);
            }
            $article->save();
            $article->refresh();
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
            $prices->reprice($actor->id, 'artikel', $ids, direct: $priceChosen);
            $phaseOut->later();
        });

        $audit->record('articles.updated', $actor->id, ['article' => $article->code]);

        return $response->make($article->refresh());
    }
}
