<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleAlias;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\Category;
use App\Domains\Stock\CostLayers;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockDirectory;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockReservation;
use App\Domains\Webshop\ArticlePromos;
use App\Domains\Webshop\ShopArticleTerms;
use Illuminate\Database\Eloquent\Builder;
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
            ->select(['id', 'code', 'name', 'unit', 'ean', 'category_id', 'sub_group_id', 'is_group', 'group_id', 'cost_price_cents', 'sale_price_cents', 'price_mode', 'stock_managed', 'archived_at'])
            ->withCount('subItems');

        $search = $request->search();
        if ($request->group() !== '') {
            $query->where('group_id', $request->group());
        } elseif ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $aliases = ArticleAlias::query()->select('article_id')->whereLike('alias', $pattern);
            $query->where(fn (Builder $match) => $match->whereLike('code', $pattern)->orWhereLike('name', $pattern)
                ->orWhere('ean', $search)->orWhereIn('id', $aliases));
        } else {
            $query->whereNull('group_id');
        }
        if ($request->category() !== '') {
            // The chosen category and the ones below it (three levels at most).
            $children = Category::query()->select('id')->where('parent_id', $request->category());
            $grandChildren = Category::query()->select('id')->whereIn('parent_id', Category::query()->select('id')->where('parent_id', $request->category()));
            $query->where(fn (Builder $inCategory) => $inCategory->where('category_id', $request->category())
                ->orWhereIn('category_id', $children)->orWhereIn('category_id', $grandChildren));
        }
        if ($request->boolean('without_category')) {
            $query->whereNull('category_id')->whereNull('group_id');
        }
        if ($request->boolean('concept')) {
            // A concept is not in the webshop: no published terms (an article without terms was never put there).
            $query->whereNotIn('id', ShopArticleTerms::query()->select('article_id')->where('published', true));
        }
        if ($request->supplier() !== '') {
            $query->whereIn('id', ArticleSupplier::query()->select('article_id')->where('supplier_id', $request->supplier()));
        }
        if ($request->kind() !== '') {
            $query->where('sub_group_id', $request->kind());
        }
        if ($request->stock() !== '') {
            // Stock lives on sub-articles: an article group shows when one of its sub-articles matches.
            $ids = $request->stock() === ListArticlesRequest::WITH_STOCK ? $stock->withStock() : $stock->belowMinimum();
            $query->where(fn (Builder $withStock) => $withStock->whereIn('id', $ids)
                ->orWhereIn('id', Article::query()->select('group_id')->whereNotNull('group_id')->whereIn('id', $ids)));
        }
        if ($request->status() === ListArticlesRequest::ARCHIVED) {
            $query->whereNotNull('archived_at');
        } elseif ($request->status() === ListArticlesRequest::ACTIVE) {
            $query->whereNull('archived_at');
        }

        $page = $query->orderBy('code')->orderBy('id')->paginate(perPage: $request->perPage(), page: $request->pageNumber());

        $articleIds = [];
        $groupIds = [];
        $plainIds = [];
        foreach ($page->items() as $article) {
            $articleIds[] = $article->id;
            if ($article->is_group) {
                $groupIds[] = $article->id;
            } elseif ($article->stock_managed) {
                $plainIds[] = $article->id;
            }
        }
        // The stock of an article group is the sum of its sub-articles; a plain article shows its own.
        $subOf = [];
        if ($groupIds !== []) {
            foreach (Article::query()->select(['id', 'group_id'])->whereIn('group_id', $groupIds)->where('stock_managed', true)->whereNull('archived_at')->get() as $sub) {
                $subOf[$sub->id] = (string) $sub->group_id;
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
            $stockRow = $members === [] || (! $article->is_group && ! $article->stock_managed) ? null : self::stockOf($members, $levels, $reserved, $values, $orderCounts);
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
     * Work orders with a reservation per article (the "2 werkorders" line under Gereserveerd).
     *
     * @param  list<string>  $articleIds
     * @return array<string, int>
     */
    private function reservingOrders(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $counts = [];
        $rows = StockReservation::query()->select('article_id')->selectRaw('count(distinct work_order_id) as orders')
            ->whereIn('article_id', $articleIds)->whereNotNull('work_order_id')->groupBy('article_id')->get();
        foreach ($rows as $row) {
            $counts[$row->article_id] = (int) (is_numeric($count = $row->getAttributes()['orders'] ?? 0) ? $count : 0);
        }

        return $counts;
    }

    /**
     * The stock columns of the list for one article or the members of a group: on hand, reserved, available, minimum,
     * location, value in cents and the number of work orders that reserve (a missing level = nothing in stock).
     *
     * @param  list<string>  $members
     * @param  Collection<string, StockLevel>  $levels
     * @param  array<string, int>  $reserved
     * @param  array<string, array{value_cents: int, unknown: int}>  $values
     * @param  array<string, int>  $orderCounts
     * @return array{on_hand: string, reserved: string, available: string, min_qty: string, location: string, below_minimum: bool, value_cents: int, orders: int}
     */
    private static function stockOf(array $members, Collection $levels, array $reserved, array $values, array $orderCounts): array
    {
        $onHand = 0;
        $minimum = 0;
        $held = 0;
        $value = 0;
        $orders = 0;
        $location = '';
        foreach ($members as $id) {
            $level = $levels->get($id);
            $onHand += $level === null ? 0 : Quantity::parse($level->on_hand);
            $minimum += $level === null ? 0 : Quantity::parse($level->min_qty);
            $location = $location !== '' ? $location : ($level->location ?? '');
            $held += $reserved[$id] ?? 0;
            $value += $values[$id]['value_cents'] ?? 0;
            $orders += $orderCounts[$id] ?? 0;
        }

        return [
            'on_hand' => Quantity::format($onHand),
            'reserved' => Quantity::format($held),
            'available' => Quantity::format($onHand - $held),
            'min_qty' => Quantity::format($minimum),
            'location' => count($members) > 1 ? '' : $location,
            'below_minimum' => $minimum > 0 && $onHand - $held < $minimum,
            'value_cents' => $value,
            'orders' => $orders,
        ];
    }
}
