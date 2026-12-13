<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleAlias;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\Category;
use App\Domains\Stock\StockDirectory;
use App\Domains\Webshop\ArticlePromos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * The articles, searched, filtered and paged on the server. Without a search text only articles and article groups
 * show (sub-articles are in their group); a search finds sub-articles too, also on EAN and old number.
 */
final class ListArticlesController
{
    public function __invoke(ListArticlesRequest $request, StockDirectory $stock, ArticlePromos $promos): JsonResponse
    {
        $query = Article::query()
            ->select(['id', 'code', 'name', 'unit', 'ean', 'category_id', 'sub_group_id', 'is_group', 'group_id', 'cost_price_cents', 'sale_price_cents', 'price_mode', 'archived_at'])
            ->withCount('subItems');

        $search = $request->search();
        if ($search !== '') {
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

        $items = $page->items();
        $promoStatus = $promos->statusOf(array_values(array_map(static fn (Article $article): string => $article->id, $items)));
        $data = [];
        foreach ($items as $article) {
            $data[] = [...ArticleData::summary($article), 'promo' => $promoStatus[$article->id] ?? null];
        }

        return new JsonResponse(['data' => $data, 'total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage()]);
    }
}
