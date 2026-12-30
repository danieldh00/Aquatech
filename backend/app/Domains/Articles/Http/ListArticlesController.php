<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Stock\CostLayers;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockDirectory;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockReservation;
use App\Domains\Webshop\ArticlePromos;
use App\Domains\Webshop\ShopArticleTerms;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

/**
 * The articles, searched, filtered and paged on the server. Without a search text only articles and article groups
 * show (sub-articles are in their group); a search finds sub-articles too, also on EAN and old number.
 */
final class ListArticlesController
{
    public function __invoke(ListArticlesRequest $request, StockDirectory $stock, StockLedger $ledger, ArticlePromos $promos, CostLayers $layers): JsonResponse
    {
        $query = Article::query()
            ->select(['id', 'code', 'name', 'unit', 'ean', 'category_id', 'sub_group_id', 'is_group', 'group_id', 'cost_price_cents', 'sale_price_cents', 'price_mode', 'stock_managed', 'phase_out', 'sub_sort', 'archived_at'])
            ->selectRaw('jsonb_array_length(specifications_draft) as spec_draft_count')
            ->withCount('subItems');

        ArticleListFilter::apply($query, $request, $stock);

        if ($request->group() !== '') {
            // The sub-articles of one group in the order set by dragging; without one (0) they follow by code.
            $query->orderByRaw('CASE WHEN sub_sort = 0 THEN 1 ELSE 0 END')->orderBy('sub_sort');
        }
        $page = $query->orderBy('code')->orderBy('id')->paginate(perPage: $request->perPage(), page: $request->pageNumber());

        $articleIds = [];
        $groupIds = [];
        $plainIds = [];
        $ending = [];
        foreach ($page->items() as $article) {
            $articleIds[] = $article->id;
            if ($article->phase_out) {
                $ending[$article->id] = true;
            }
            if ($article->is_group) {
                $groupIds[] = $article->id;
            } elseif ($article->stock_managed) {
                $plainIds[] = $article->id;
            }
        }
        // The stock of an article group is the sum of its sub-articles; a plain article shows its own.
        $subOf = [];
        if ($groupIds !== []) {
            foreach (Article::query()->select(['id', 'group_id', 'phase_out'])->whereIn('group_id', $groupIds)->where('stock_managed', true)->whereNull('archived_at')->get() as $sub) {
                $subOf[$sub->id] = (string) $sub->group_id;
                if ($sub->phase_out) {
                    $ending[$sub->id] = true;
                }
            }
        }
        $stockIds = [...$plainIds, ...array_keys($subOf)];
        /** @var Collection<string, StockLevel> $levels */
        $levels = $stockIds === [] ? collect() : StockLevel::query()->select(['article_id', 'on_hand', 'min_qty', 'location'])->whereIn('article_id', $stockIds)->get()->keyBy('article_id');
        $reserved = $ledger->reserved($stockIds);
        $values = $layers->valueByArticle($stockIds);
        $orderCounts = $this->reservingOrders($stockIds);
        $published = ShopArticleTerms::query()->select('article_id')->where('published', true)->whereIn('article_id', $articleIds)->pluck('article_id')->all();

        $promoStatus = $promos->statusOf($articleIds);
        $data = [];
        foreach ($page->items() as $article) {
            $members = $article->is_group ? array_keys(array_filter($subOf, static fn (string $group): bool => $group === $article->id)) : [$article->id];
            $stockRow = $members === [] || (! $article->is_group && ! $article->stock_managed) ? null : self::stockOf($members, $ending, $levels, $reserved, $values, $orderCounts);
            $data[] = [
                ...ArticleData::summary($article),
                'promo' => $promoStatus[$article->id] ?? null,
                'stock' => $stockRow,
                'shop_published' => in_array($article->id, $published, true),
            ];
        }

        return new JsonResponse(['data' => $data, 'total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage()]);
    }

    /**
     * The work orders that reserve each article (a group counts a work order once, however many sub-articles it reserves).
     *
     * @param  list<string>  $articleIds
     * @return array<string, list<string>>
     */
    private function reservingOrders(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $orders = [];
        $rows = StockReservation::query()->select(['article_id', 'work_order_id'])->distinct()
            ->whereIn('article_id', $articleIds)->whereNotNull('work_order_id')->get();
        foreach ($rows as $row) {
            $orders[$row->article_id][] = (string) $row->work_order_id;
        }

        return $orders;
    }

    /**
     * The stock columns of the list for one article or the members of a group: on hand, reserved, available, minimum,
     * location, value in cents and the number of work orders that reserve (a missing level = nothing in stock).
     *
     * @param  list<string>  $members
     * @param  array<string, true>  $ending  what is phased out: it has no minimum any more
     * @param  Collection<string, StockLevel>  $levels
     * @param  array<string, int>  $reserved
     * @param  array<string, array{value_cents: int, unknown: int}>  $values
     * @param  array<string, list<string>>  $orderIds
     * @return array{on_hand: string, reserved: string, available: string, min_qty: string, location: string, below_minimum: bool, value_cents: int, orders: int}
     */
    private static function stockOf(array $members, array $ending, Collection $levels, array $reserved, array $values, array $orderIds): array
    {
        $onHand = 0;
        $minimum = 0;
        $held = 0;
        $value = 0;
        $orders = [];
        $location = '';
        foreach ($members as $id) {
            $level = $levels->get($id);
            $onHand += $level === null ? 0 : Quantity::parse($level->on_hand);
            $minimum += $level === null || isset($ending[$id]) ? 0 : Quantity::parse($level->min_qty);
            $location = $location !== '' ? $location : ($level->location ?? '');
            $held += $reserved[$id] ?? 0;
            $value += $values[$id]['value_cents'] ?? 0;
            $orders = [...$orders, ...($orderIds[$id] ?? [])];
        }

        return [
            'on_hand' => Quantity::format($onHand),
            'reserved' => Quantity::format($held),
            'available' => Quantity::format($onHand - $held),
            'min_qty' => Quantity::format($minimum),
            'location' => count($members) > 1 ? '' : $location,
            'below_minimum' => $minimum > 0 && $onHand - $held < $minimum,
            'value_cents' => $value,
            'orders' => count(array_unique($orders)),
        ];
    }
}
