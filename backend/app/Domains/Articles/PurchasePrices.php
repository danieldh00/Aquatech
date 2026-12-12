<?php

namespace App\Domains\Articles;

use Illuminate\Database\Eloquent\Builder;

/**
 * What the domain Purchasing may read and change of articles (ADR 0035), never through the models: the article facts
 * an order line needs, the supplier links, and the purchase price. A new purchase price on an article in price mode
 * `factor` moves the sale price at once (PriceFactors, ADR 0023). A backup supplier never changes article prices; the
 * caller decides that with `followsPrice`.
 */
final class PurchasePrices
{
    public function __construct(private readonly PriceFactors $factors) {}

    /**
     * Article facts by id, also archived ones and groups (the caller refuses those).
     *
     * @param  list<string>  $articleIds
     * @return array<string, array{id: string, code: string, name: string, unit: string, ean: string|null, is_group: bool, archived: bool, cost_price_cents: int|null, sale_price_cents: int|null, price_mode: string}>
     */
    public function articles(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }

        return $this->read(Article::query()->whereIn('id', $articleIds));
    }

    /**
     * Every article of the organisation, for matching a price list on code and EAN.
     *
     * @return array<string, array{id: string, code: string, name: string, unit: string, ean: string|null, is_group: bool, archived: bool, cost_price_cents: int|null, sale_price_cents: int|null, price_mode: string}>
     */
    public function allArticles(): array
    {
        return $this->read(Article::query());
    }

    /**
     * The supplier links of the given articles (or of all articles), preferred first.
     *
     * @param  list<string>|null  $articleIds
     * @return array<string, list<array{supplier_id: string, supplier_sku: string, cost_price_cents: int|null, order_qty: int, preferred: bool}>>
     */
    public function supplierLinks(?array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $query = ArticleSupplier::query()->select(['article_id', 'supplier_id', 'supplier_sku', 'cost_price_cents', 'order_qty', 'preferred'])
            ->orderByDesc('preferred')->orderBy('created_at')->orderBy('id');
        if ($articleIds !== null) {
            $query->whereIn('article_id', $articleIds);
        }
        $links = [];
        foreach ($query->get() as $link) {
            $links[$link->article_id][] = [
                'supplier_id' => $link->supplier_id,
                'supplier_sku' => $link->supplier_sku,
                'cost_price_cents' => $link->cost_price_cents,
                'order_qty' => $link->order_qty,
                'preferred' => $link->preferred,
            ];
        }

        return $links;
    }

    /**
     * The sale price the price factor would give for this article at the given purchase price; null for an article in
     * fixed price mode or without any factor.
     */
    public function salePriceFor(string $articleId, int $costPriceCents): ?int
    {
        $article = Article::query()->select(['id', 'category_id', 'cost_price_cents', 'price_factor', 'price_mode'])->find($articleId);
        if ($article === null || $article->price_mode !== Article::PRICE_FACTOR) {
            return null;
        }
        $article->cost_price_cents = $costPriceCents;

        return $this->factors->forArticle($article)['price_cents'];
    }

    /**
     * Sets the purchase price of an article; the sale price follows when the article is in price mode `factor`.
     * Returns true when the price changed. Call inside the caller's transaction.
     */
    public function recordCostPrice(string $articleId, int $costPriceCents, ?string $actorId, string $source): bool
    {
        $changed = Article::query()->whereKey($articleId)
            ->where(fn (Builder $query) => $query->whereNull('cost_price_cents')->orWhere('cost_price_cents', '<>', $costPriceCents))
            ->update(['cost_price_cents' => $costPriceCents]);
        if ($changed === 0) {
            return false;
        }
        $this->factors->reprice($actorId, $source, [$articleId]);

        return true;
    }

    /**
     * Saves the price of a supplier at an article: a new link (preferred when the article has no supplier yet) or an
     * update of the existing one. Empty order quantity or lead time leaves the current value. Returns whether the
     * supplier is the one whose price the article follows (preferred, or the first supplier).
     */
    public function saveSupplierPrice(string $articleId, string $supplierId, string $supplierSku, int $costPriceCents, ?int $orderQty, ?int $leadDays): bool
    {
        $link = ArticleSupplier::query()->where('article_id', $articleId)->where('supplier_id', $supplierId)->first();
        if ($link === null) {
            $first = ! ArticleSupplier::query()->where('article_id', $articleId)->exists();
            $link = new ArticleSupplier;
            $link->forceFill(['article_id' => $articleId, 'supplier_id' => $supplierId, 'preferred' => $first, 'order_qty' => 1]);
        }
        $link->cost_price_cents = $costPriceCents;
        if ($supplierSku !== '') {
            $link->supplier_sku = $supplierSku;
        }
        if ($orderQty !== null) {
            $link->order_qty = $orderQty;
        }
        if ($leadDays !== null) {
            $link->lead_days = $leadDays;
        }
        $link->save();

        return $link->preferred;
    }

    /**
     * @param  Builder<Article>  $query
     * @return array<string, array{id: string, code: string, name: string, unit: string, ean: string|null, is_group: bool, archived: bool, cost_price_cents: int|null, sale_price_cents: int|null, price_mode: string}>
     */
    private function read(Builder $query): array
    {
        $articles = [];
        foreach ($query->select(['id', 'code', 'name', 'unit', 'ean', 'is_group', 'archived_at', 'cost_price_cents', 'sale_price_cents', 'price_mode'])->get() as $article) {
            $articles[$article->id] = [
                'id' => $article->id,
                'code' => $article->code,
                'name' => $article->name,
                'unit' => $article->unit,
                'ean' => $article->ean,
                'is_group' => $article->is_group,
                'archived' => $article->archived_at !== null,
                'cost_price_cents' => $article->cost_price_cents,
                'sale_price_cents' => $article->sale_price_cents,
                'price_mode' => $article->price_mode,
            ];
        }

        return $articles;
    }
}
