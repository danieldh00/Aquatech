<?php

namespace App\Domains\Articles;

use App\Domains\Articles\Composition\Compositions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What the domain Purchasing may read and change of articles (ADR 0035), never through the models: the article facts
 * an order line needs, the supplier links, and the purchase price. A new purchase price on an article in price mode
 * `factor` moves the sale price at once (PriceFactors, ADR 0023). A backup supplier never changes article prices; the
 * caller decides that with `followsPrice`.
 */
final class PurchasePrices
{
    public function __construct(private readonly PriceFactors $factors, private readonly Compositions $compositions) {}

    /**
     * Article facts by id, also archived ones and groups (the caller refuses those).
     *
     * @param  list<string>  $articleIds
     * @return array<string, array{id: string, code: string, name: string, unit: string, ean: string|null, category_id: string|null, is_group: bool, archived: bool, bookable: bool, phase_out: bool, cost_price_cents: int|null, sale_price_cents: int|null, price_mode: string}>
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
     * @return array<string, array{id: string, code: string, name: string, unit: string, ean: string|null, category_id: string|null, is_group: bool, archived: bool, bookable: bool, phase_out: bool, cost_price_cents: int|null, sale_price_cents: int|null, price_mode: string}>
     */
    public function allArticles(): array
    {
        return $this->read(Article::query());
    }

    /**
     * The supplier links of the given articles (or of all articles), preferred first.
     *
     * @param  list<string>|null  $articleIds
     * @return array<string, list<array{supplier_id: string, supplier_sku: string, cost_price_cents: int|null, order_qty: int, preferred: bool, supplier_product_name: string, supplier_note: string}>>
     */
    public function supplierLinks(?array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $query = ArticleSupplier::query()->select(['article_id', 'supplier_id', 'supplier_sku', 'cost_price_cents', 'order_qty', 'preferred', 'supplier_product_name', 'supplier_note'])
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
                'supplier_product_name' => $link->supplier_product_name,
                'supplier_note' => $link->supplier_note,
            ];
        }

        return $links;
    }

    /**
     * The purchase packs of one supplier per article (Melding: TAK-0030), for a purchase order line that is a pack.
     *
     * @param  list<string>  $articleIds
     * @return array<string, list<array{name: string, qty: int, supplier_sku: string, cost_price_cents: int|null}>>
     */
    public function supplierPacks(string $supplierId, array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $links = [];
        foreach (ArticleSupplier::query()->select(['id', 'article_id'])->where('supplier_id', $supplierId)->whereIn('article_id', $articleIds)->get() as $link) {
            $links[$link->id] = $link->article_id;
        }
        if ($links === []) {
            return [];
        }
        $packs = [];
        foreach (ArticleSupplierPack::query()->select(['article_supplier_id', 'name', 'qty', 'supplier_sku', 'cost_price_cents'])->whereIn('article_supplier_id', array_keys($links))->orderBy('sort')->orderBy('id')->get() as $pack) {
            $packs[$links[$pack->article_supplier_id]][] = ['name' => $pack->name, 'qty' => $pack->qty, 'supplier_sku' => $pack->supplier_sku, 'cost_price_cents' => $pack->cost_price_cents];
        }

        return $packs;
    }

    /**
     * The purchase packs of the preferred supplier link per article (cheapest-combination input), in the order the buyer set.
     *
     * @param  list<string>  $articleIds
     * @return array<string, list<array{name: string, qty: int, supplier_sku: string, cost_price_cents: int|null}>>
     */
    public function preferredPacks(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $links = ArticleSupplier::query()->select(['id', 'article_id'])->whereIn('article_id', $articleIds)->orderByDesc('preferred')->orderBy('created_at')->orderBy('id')->get();
        $linkOf = [];
        foreach ($links as $link) {
            $linkOf[$link->article_id] ??= $link->id;
        }
        if ($linkOf === []) {
            return [];
        }
        $articleOf = array_flip($linkOf);
        $packs = [];
        foreach (ArticleSupplierPack::query()->select(['article_supplier_id', 'name', 'qty', 'supplier_sku', 'cost_price_cents'])->whereIn('article_supplier_id', array_values($linkOf))->orderBy('sort')->orderBy('id')->get() as $pack) {
            $packs[$articleOf[$pack->article_supplier_id]][] = ['name' => $pack->name, 'qty' => $pack->qty, 'supplier_sku' => $pack->supplier_sku, 'cost_price_cents' => $pack->cost_price_cents];
        }

        return $packs;
    }

    /**
     * The sale price the price factor would give for this article at the given purchase price; null for an article in
     * fixed price mode or without any factor.
     */
    public function salePriceFor(string $articleId, int $costPriceCents): ?int
    {
        $article = Article::query()->select(['id', 'category_id', 'cost_price_cents', 'transport_cost_cents', 'price_factor', 'price_mode'])->find($articleId);
        if ($article === null || $article->price_mode !== Article::PRICE_FACTOR) {
            return null;
        }
        $article->cost_price_cents = $costPriceCents;

        return $this->factors->forArticle($article)['price_cents'];
    }

    /**
     * Sets the purchase price of an article; for an article in price mode `factor` the new price shows as a proposal (TAK-0165).
     * Returns true when the price changed. Call inside the caller's transaction.
     */
    public function recordCostPrice(string $articleId, int $costPriceCents, ?string $actorId, string $source): bool
    {
        $old = Article::query()->whereKey($articleId)->value('cost_price_cents');
        $changed = Article::query()->whereKey($articleId)
            ->where(fn (Builder $query) => $query->whereNull('cost_price_cents')->orWhere('cost_price_cents', '<>', $costPriceCents))
            ->update(['cost_price_cents' => $costPriceCents]);
        if ($changed === 0) {
            return false;
        }
        ArticleCostHistory::note($articleId, is_int($old) ? $old : null, $costPriceCents, $source, $actorId);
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
            $link->lead_days_min = $leadDays;
        }
        $link->save();

        if ($link->preferred) {
            return true;
        }
        $leading = ArticleSupplier::query()->where('article_id', $articleId)->orderByDesc('preferred')->orderBy('created_at')->orderBy('id')->first(['id']);

        return $leading?->id === $link->id;
    }

    /**
     * Puts the price of a receipt or invoice on the link of this supplier, so the next order starts from it (Melding:
     * TAK-0532). For a pack line whose pack has its own price that pack gets it (price per piece times its content) and
     * the price of loose pieces stays; otherwise the link itself. Returns the new price, or null when the article is not
     * linked to this supplier or the price was already right. Call inside the caller's transaction.
     */
    public function followSupplierPrice(string $articleId, string $supplierId, string $packName, ?int $packQty, int $costPriceCents): ?int
    {
        $link = ArticleSupplier::query()->where('article_id', $articleId)->where('supplier_id', $supplierId)->first(['id', 'cost_price_cents']);
        if ($link === null) {
            return null;
        }
        $pack = $packName === '' || $packQty === null ? null : ArticleSupplierPack::query()->where('article_supplier_id', $link->id)
            ->where('qty', $packQty)->whereRaw('lower(name) = ?', [mb_strtolower($packName)])->whereNotNull('cost_price_cents')
            ->orderByDesc('sort')->orderByDesc('id')->first(['id', 'qty', 'cost_price_cents']);
        if ($pack !== null) {
            // The order line has the pack price rounded per piece: the same rounded price is no change.
            if ((int) round((int) $pack->cost_price_cents / $pack->qty) === $costPriceCents) {
                return null;
            }
            ArticleSupplierPack::query()->whereKey($pack->id)->update(['cost_price_cents' => $costPriceCents * $pack->qty]);

            return $costPriceCents;
        }
        if ($link->cost_price_cents === $costPriceCents) {
            return null;
        }
        ArticleSupplier::query()->whereKey($link->id)->update(['cost_price_cents' => $costPriceCents]);

        return $costPriceCents;
    }

    /**
     * Active, non-group article ids by code (compared without capitals), for codes typed by the user.
     *
     * @param  list<string>  $codes
     * @return array<string, string> upper-case code to id
     */
    public function idsByCode(array $codes): array
    {
        if ($codes === []) {
            return [];
        }
        $ids = [];
        $query = Article::query()->select(['id', 'code'])->whereNull('archived_at')->where('is_group', false)
            ->whereIn(DB::raw('upper(code)'), array_values(array_unique(array_map(static fn (string $code): string => mb_strtoupper($code), $codes))));
        foreach ($query->get() as $article) {
            $ids[mb_strtoupper($article->code)] = $article->id;
        }

        return $ids;
    }

    /**
     * The articles of the list that the supplier delivers to the customer (Melding: TAK-0022): flag "Laten leveren
     * door leverancier", not archived and not a group.
     *
     * @param  list<string>  $articleIds
     * @return list<string>
     */
    public function supplierDeliversAmong(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }

        $ids = [];
        foreach (Article::query()->whereIn('id', array_values(array_unique($articleIds)))->where('supplier_delivers', true)->where('phase_out', false)
            ->where('is_group', false)->whereNull('archived_at')->select(['id'])->get() as $article) {
            $ids[] = $article->id;
        }

        return $ids;
    }

    /**
     * Parent category per category id (null for a top category), to walk up from the category of an article.
     *
     * @return array<string, string|null>
     */
    public function categoryParents(): array
    {
        $parents = [];
        foreach (Category::query()->select(['id', 'parent_id'])->get() as $category) {
            $parents[$category->id] = $category->parent_id;
        }

        return $parents;
    }

    /**
     * Adds an article for an unknown row of a price list (ADR 0127): code = the supplier's article number, unit `st`,
     * price mode `factor` (`firstSalePrice` sets the sale price once the supplier is linked), not in the webshop (no shop
     * terms). Gives the id, or an error text when the code is not usable or already taken. Call inside the caller's
     * transaction.
     *
     * @return array{id?: string, error?: string}
     */
    public function createForPriceList(string $code, string $name, ?string $ean, ?int $costPriceCents, string $note): array
    {
        if (preg_match(ArticleCode::FREE_CODE_PATTERN, $code) !== 1) {
            return ['error' => ArticleText::get('code_invalid')];
        }
        if (CodeRegistry::taken($code)) {
            return ['error' => ArticleText::get('code_taken', ['code' => $code])];
        }
        // A barcode that is not valid or already in use (article or packaging) is left out, never a refusal.
        $ean = $ean === null ? null : Ean::clean($ean);
        if ($ean !== null && Http\ArticleFields::eanTaken($ean, null)) {
            $ean = null;
        }
        $article = new Article;
        $article->forceFill([
            'code' => $code,
            'name' => mb_substr($name !== '' ? $name : $code, 0, 200),
            'unit' => 'st',
            'ean' => $ean,
            'notes' => mb_substr($note, 0, 500),
            'price_mode' => Article::PRICE_FACTOR,
            'cost_price_cents' => $costPriceCents,
            'is_group' => false,
            'sub_values' => [],
        ])->save();

        return ['id' => $article->id];
    }

    /**
     * Gives an article that was just added its first sale price from the factor (a new article is a direct choice,
     * TAK-0165). Call it after the supplier is linked, because the supplier can give the factor.
     */
    public function firstSalePrice(string $articleId, ?string $actorId): void
    {
        $this->factors->reprice($actorId, 'prijslijst', [$articleId], direct: true);
    }

    /**
     * Archives an article that vanished from a price list; never an article group. A part of an active composed product
     * stays: `used_in` then has the codes of those products. The check and the update run under the lock of the
     * compositions (Melding: TAK-0455).
     *
     * @return array{archived: bool, used_in: list<string>}
     */
    public function archive(string $articleId): array
    {
        return DB::transaction(function () use ($articleId): array {
            $this->compositions->lock();
            $usedIn = $this->compositions->usedIn([$articleId])[$articleId] ?? [];

            return [
                'archived' => $usedIn === [] && Article::query()->whereKey($articleId)->where('is_group', false)->whereNull('archived_at')->update(['archived_at' => now()]) === 1,
                'used_in' => $usedIn,
            ];
        });
    }

    /**
     * @param  Builder<Article>  $query
     * @return array<string, array{id: string, code: string, name: string, unit: string, ean: string|null, category_id: string|null, is_group: bool, archived: bool, bookable: bool, phase_out: bool, cost_price_cents: int|null, sale_price_cents: int|null, price_mode: string}>
     */
    private function read(Builder $query): array
    {
        $articles = [];
        foreach ($query->select(['id', 'code', 'name', 'unit', 'ean', 'category_id', 'is_group', 'archived_at', 'phase_out', 'phase_out_archived', 'cost_price_cents', 'sale_price_cents', 'price_mode'])->get() as $article) {
            $articles[$article->id] = [
                'id' => $article->id,
                'code' => $article->code,
                'name' => $article->name,
                'unit' => $article->unit,
                'ean' => $article->ean,
                'category_id' => $article->category_id,
                'is_group' => $article->is_group,
                'archived' => $article->archived_at !== null,
                'bookable' => $article->isBookable(),
                'phase_out' => $article->phase_out,
                'cost_price_cents' => $article->cost_price_cents,
                'sale_price_cents' => $article->sale_price_cents,
                'price_mode' => $article->price_mode,
            ];
        }

        return $articles;
    }
}
