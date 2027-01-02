<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleCostHistory;
use App\Domains\Articles\ArticlePackaging;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\Composition\Compositions;
use App\Domains\Articles\PriceFactors;
use App\Domains\Articles\PumpCurves\NewSubItemCurves;
use App\Domains\Articles\SubItems\SubItemLinks;
use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Copies a sub-article into a new one with another option value (Melding: TAK-0137). It takes over what describes the
 * article (unit, VAT, category, texts, specifications, price mode and factor, stock settings, shipping, suppliers, packagings,
 * shop terms) and nothing that belongs to the original itself: stock, layers, EAN, history, reservations, pictures,
 * inbound transport, explicit business and packaging prices and the promotion. The copy stands directly below the original.
 */
final class CopySubItemController
{
    /** What the copy never takes over from the original row. */
    private const array NOT_COPIED = [
        'id', 'code', 'name', 'ean', 'manufacturer_code', 'sub_values', 'sub_sort', 'cost_price_cents', 'transport_cost_cents', 'sale_price_cents', 'business_price_cents',
        'price_proposal_dismissed_cents', 'phase_out', 'phase_out_archived',
        'created_at', 'updated_at', 'specs_looked_up_at', 'related_looked_up_at',
    ];

    public function __invoke(CopySubItemRequest $request, Article $article, PriceFactors $prices, SubItemLinks $links, Compositions $compositions, NewSubItemCurves $curves, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $group = $request->group();

        $copy = $article->replicate(self::NOT_COPIED);
        $copy->forceFill([
            'code' => $request->code(),
            'name' => $request->subName(),
            'ean' => null,
            'sub_values' => $request->subValues(),
            'sub_sort' => 0,
            'cost_price_cents' => $request->filled('cost_price_cents') ? $request->integer('cost_price_cents') : null,
            'sale_price_cents' => $request->filled('sale_price_cents') ? $request->integer('sale_price_cents') : null,
            'business_price_cents' => null,
        ]);
        // The locks in the same order as saving an article: first the compositions, then the article rows.
        DB::transaction(function () use ($copy, $article, $group, $request, $prices, $links, $compositions, $curves, $actor): void {
            $compositions->lock();
            // Re-read the group under a lock, so copies made at once keep each other's new values.
            $locked = Article::query()->lockForUpdate()->findOrFail($group->id);
            $locked->options = $request->grownOptions($locked);
            $locked->save();
            $copy->save();
            $this->copyRelated($article, $copy);
            $compositions->save($copy, $compositions->partsOf([$article->id])[$article->id] ?? []);
            ArticleCostHistory::note($copy->id, null, $copy->cost_price_cents, 'artikel', $actor->id);
            $prices->reprice($actor->id, 'artikel', [$copy->id], direct: true);
            $links->placeAfter($group, $copy, $article);
            $curves->fillLater($group, $copy->id);
        });

        $audit->record('articles.sub_item_copied', $actor->id, ['article' => $copy->code, 'from' => $article->code, 'group' => $group->code]);

        return $response->make($copy->refresh(), 201);
    }

    /** Suppliers, packagings and shop terms of the original, for the copy. */
    private function copyRelated(Article $from, Article $to): void
    {
        // Price and supplier article number are size-specific: the copy gets neither, so orders and incoming documents never link the copy to the original's part.
        foreach (ArticleSupplier::query()->where('article_id', $from->id)->get() as $link) {
            $new = $link->replicate(['id', 'created_at', 'updated_at']);
            $new->forceFill(['article_id' => $to->id, 'cost_price_cents' => null, 'supplier_sku' => ''])->save();
        }
        $terms = ShopArticleTerms::query()->where('article_id', $from->id)->first();
        if ($terms !== null) {
            $new = new ShopArticleTerms;
            $new->forceFill([
                'article_id' => $to->id, 'published' => $terms->published, 'pack_size' => $terms->pack_size, 'min_qty' => $terms->min_qty,
                'price_tiers' => $terms->price_tiers, 'brand' => $terms->brand,
            ])->save();
        }
        // A packaging of packagings points at its parent: the copies get new ids, the parents follow. The prices of a packaging
        // are the original's own: for another size they would be wrong, so the copy follows the price per unit.
        $ids = [];
        $packagings = ArticlePackaging::query()->where('article_id', $from->id)->orderBy('sort')->get();
        foreach ($packagings as $packaging) {
            $ids[$packaging->id] = (string) Str::uuid();
        }
        foreach ($packagings as $packaging) {
            $new = $packaging->replicate(['id', 'created_at', 'updated_at']);
            $new->forceFill([
                'id' => $ids[$packaging->id], 'article_id' => $to->id, 'ean' => null, 'sale_price_cents' => null, 'business_price_cents' => null,
                'parent_id' => $packaging->parent_id === null ? null : ($ids[$packaging->parent_id] ?? null),
            ])->save();
        }
    }
}
