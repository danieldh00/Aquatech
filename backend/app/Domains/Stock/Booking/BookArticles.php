<?php

namespace App\Domains\Stock\Booking;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\CategoryScope;
use App\Domains\Stock\CostLayers;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockLevel;
use App\Domains\Suppliers\Supplier;

/**
 * The articles of the page "Voorraad boeken" (Melding: TAK-0322) with what the page and the Excel file show: stock,
 * purchase price, transport, cost price, minimum and maximum stock and the order unit of the supplier line. The same
 * list feeds the page, the Excel download and the check of the import. `freight_last` is the last
 * receipt with freight, which a new receipt takes its estimate from; `freight_unit` is the same per unit in ten-thousandths of a
 * euro, null when the transport cost of the article was changed by hand since then (Melding: TAK-0679).
 *
 * @phpstan-type BookLine array{id: string, code: string, name: string, unit: string, group_code: string, group_name: string, on_hand: int, cost_price_cents: int|null, transport_cost_cents: int|null, freight_unit: int|null, freight_last: array{cents: int, quantity: int}|null, landed_cents: int|null, min_qty: int, max_qty: int|null, supplier_link_id: string|null, supplier: string, manufacturer_code: string, order_qty: int|null}
 */
final class BookArticles
{
    /** More lines than this are refused: choose a smaller category. */
    public const int MAX_LINES = 3000;

    /**
     * Active articles that can hold stock (no article groups) of the chosen categories (and the ones below them), of
     * one supplier and/or exactly these ids; with none of these filters nothing is listed. A sub-article without a
     * category counts in that of its article group (Melding: TAK-0675).
     *
     * @param  list<string>  $categoryIds
     * @param  list<string>  $articleIds
     * @return list<BookLine>
     *
     * @throws BookingTooLarge
     */
    public function select(array $categoryIds, ?string $supplierId, array $articleIds): array
    {
        if ($categoryIds === [] && $supplierId === null && $articleIds === []) {
            return [];
        }
        $query = Article::query()->select(['id', 'code', 'name', 'unit', 'group_id', 'cost_price_cents', 'transport_cost_cents'])
            ->where('is_group', false)->bookable();
        $wanted = CategoryScope::withChildren($categoryIds);
        if ($wanted !== null) {
            $query->ownOrOfGroup('category_id', $wanted);
        }
        if ($supplierId !== null) {
            $query->whereIn('id', ArticleSupplier::query()->where('supplier_id', $supplierId)->select('article_id'));
        }
        if ($articleIds !== []) {
            $query->whereIn('id', $articleIds);
        }
        if ((clone $query)->count() > self::MAX_LINES) {
            throw new BookingTooLarge(self::MAX_LINES);
        }

        return $this->lines($query->orderBy('code')->get(), $supplierId);
    }

    /**
     * The same lines for articles found some other way (the import), keyed by article id.
     *
     * @param  list<string>  $ids
     * @return array<string, BookLine>
     */
    public function byIds(array $ids): array
    {
        $articles = Article::query()->select(['id', 'code', 'name', 'unit', 'group_id', 'cost_price_cents', 'transport_cost_cents'])->whereIn('id', $ids)->get();
        $lines = [];
        foreach ($this->lines($articles, null) as $line) {
            $lines[$line['id']] = $line;
        }

        return $lines;
    }

    /**
     * @param  iterable<Article>  $articles
     * @return list<BookLine>
     */
    private function lines(iterable $articles, ?string $supplierId): array
    {
        $articles = is_array($articles) ? $articles : iterator_to_array($articles, false);
        $ids = array_map(static fn (Article $article): string => $article->id, $articles);
        $groupIds = array_values(array_unique(array_filter(array_map(static fn (Article $article): ?string => $article->group_id, $articles))));
        $groups = $groupIds === [] ? [] : Article::query()->select(['id', 'code', 'name'])->whereIn('id', $groupIds)->get()->keyBy('id');

        $levels = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (StockLevel::query()->select(['article_id', 'on_hand', 'min_qty', 'reorder_qty'])->whereIn('article_id', $chunk)->get() as $level) {
                $levels[$level->article_id] = $level;
            }
        }

        $freight = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            // The same layer as CostLayers::estimateFreight().
            $last = StockLayer::query()->selectRaw('distinct on (article_id) article_id, quantity, freight_cents')->whereIn('article_id', $chunk)->whereNotNull('freight_cents')
                ->orderBy('article_id')->orderByDesc('received_at')->orderByDesc('created_at')->orderByDesc('id')->get();
            foreach ($last as $layer) {
                $freight[$layer->article_id] = ['cents' => (int) $layer->freight_cents, 'quantity' => Quantity::parse($layer->quantity)];
            }
        }

        $links = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (ArticleSupplier::query()->whereIn('article_id', $chunk)->orderByDesc('preferred')->orderBy('id')->get() as $link) {
                $links[$link->article_id][] = $link;
            }
        }
        $suppliers = Supplier::query()->select(['id', 'name'])->whereIn('id', array_values(array_unique(array_map(static fn (ArticleSupplier $link): string => $link->supplier_id, array_merge([], ...array_values($links))))))->get()->keyBy('id');

        $lines = [];
        foreach ($articles as $article) {
            $level = $levels[$article->id] ?? null;
            $link = $this->link($links[$article->id] ?? [], $supplierId);
            $last = $freight[$article->id] ?? null;
            $follows = $last !== null && CostLayers::freightShare($last['cents'], $last['quantity'], Quantity::SCALE) === $article->transport_cost_cents;
            $group = $article->group_id === null ? null : ($groups[$article->group_id] ?? null);
            $lines[] = [
                'id' => $article->id,
                'code' => $article->code,
                'name' => $article->name,
                'unit' => $article->unit,
                'group_code' => $group === null ? '' : $group->code,
                'group_name' => $group === null ? '' : $group->name,
                'on_hand' => $level === null ? 0 : Quantity::parse($level->on_hand),
                'cost_price_cents' => $article->cost_price_cents,
                'transport_cost_cents' => $article->transport_cost_cents,
                'freight_unit' => $follows ? self::freightUnit($last['cents'], $last['quantity']) : null,
                'freight_last' => $last,
                'landed_cents' => Article::landedCost($article->cost_price_cents, $article->transport_cost_cents),
                'min_qty' => $level === null ? 0 : Quantity::parse($level->min_qty),
                'max_qty' => $level?->reorder_qty === null ? null : Quantity::parse($level->reorder_qty),
                'supplier_link_id' => $link?->id,
                'supplier' => $link === null ? '' : ($suppliers[$link->supplier_id]->name ?? ''),
                'manufacturer_code' => $link === null ? '' : $link->supplier_sku,
                'order_qty' => $link?->order_qty,
            ];
        }
        usort($lines, static fn (array $left, array $right): int => [$left['group_code'] !== '' ? $left['group_code'] : $left['code'], $left['code']] <=> [$right['group_code'] !== '' ? $right['group_code'] : $right['code'], $right['code']]);

        return $lines;
    }

    /** Freight of a whole receipt per unit, in ten-thousandths of a euro. */
    public static function freightUnit(int $cents, int $quantity): int
    {
        return (int) round($cents * 100 * Quantity::SCALE / $quantity);
    }

    /**
     * The supplier line to show and to update: the chosen supplier's, else the preferred one, else the first.
     *
     * @param  list<ArticleSupplier>  $links  preferred first
     */
    private function link(array $links, ?string $supplierId): ?ArticleSupplier
    {
        if ($supplierId !== null) {
            foreach ($links as $link) {
                if ($link->supplier_id === $supplierId) {
                    return $link;
                }
            }
        }

        return $links[0] ?? null;
    }
}
