<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleAlias;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\Category;
use App\Domains\Articles\Ean;
use App\Domains\Stock\StockDirectory;
use App\Domains\Webshop\ShopArticleTerms;
use Illuminate\Database\Eloquent\Builder;

/**
 * The filters of the article list (search, category, supplier, kind, stock, supplier delivers, status), shared by the list itself and by
 * "select everything within the filter" for bulk actions (TAK-0092), so both always see the same articles.
 */
final class ArticleListFilter
{
    /**
     * Narrows the query to the articles that match the request.
     *
     * @param  Builder<Article>  $query
     */
    public static function apply(Builder $query, ListArticlesRequest $request, StockDirectory $stock): void
    {
        $search = $request->search();
        if ($request->group() !== '') {
            $query->where('group_id', $request->group());
        } elseif ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $aliases = ArticleAlias::query()->select('article_id')->whereLike('alias', $pattern);
            $matches = static fn (Builder $match) => $match->whereLike('code', $pattern)->orWhereLike('name', $pattern)
                ->orWhereIn('ean', Ean::forms($search))->orWhereIn('id', $aliases);
            if ($request->grouped() && ! $request->loose()) {
                // A sub-article never shows as a loose row: its group comes instead, and opens under it.
                $query->whereNull('group_id')->where(fn (Builder $match) => $match->where($matches)
                    ->orWhereIn('id', Article::query()->select('group_id')->whereNotNull('group_id')->where($matches)));
            } else {
                $query->where($matches);
            }
        } elseif (! $request->loose() && ($request->grouped() || $request->supplier() === '')) {
            $query->whereNull('group_id');
        }
        if ($request->pick() !== '') {
            $query->where('is_group', $request->pick() === ListArticlesRequest::PICK_GROUP);
            if ($request->pick() === ListArticlesRequest::PICK_LOOSE) {
                $query->whereNull('group_id');
            }
        }
        if ($request->category() !== '') {
            // The chosen category and every level below it (five levels at most, TAK-0140).
            $query->ownOrOfGroup('category_id', self::withDescendants($request->category()));
        }
        if ($request->boolean('without_category')) {
            $query->whereNull('category_id')->whereNull('group_id');
        }
        if ($request->boolean('concept')) {
            // A concept is not in the webshop: no published terms (an article without terms was never put there).
            $query->whereNotIn('id', ShopArticleTerms::query()->select('article_id')->where('published', true));
        }
        if ($request->boolean('spec_drafts')) {
            // AI specifications that wait for a check (S-04); the filter sees sub-articles too.
            $query->whereRaw('jsonb_array_length(specifications_draft) > 0');
        }
        if ($request->supplier() !== '') {
            // Most supplier links are on sub-articles: the list shows their group, a selection for bulk actions takes the
            // sub-articles themselves (Melding: TAK-0525).
            $linked = ArticleSupplier::query()->select('article_id')->where('supplier_id', $request->supplier());
            $query->where(fn (Builder $match) => $match->whereIn('id', $linked)
                ->when($request->grouped(), fn (Builder $groups) => $groups->orWhereIn('id', Article::query()->select('group_id')->whereNotNull('group_id')->whereIn('id', $linked))));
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
        if ($request->supplierDelivers() === ListArticlesRequest::DELIVERS_ON) {
            // Only plain articles and sub-articles carry the option (an article group never does), so the matching
            // sub-articles are listed themselves: that lets "select everything within the filter" switch them off (TAK-0145).
            $query->where('supplier_delivers', true);
        } elseif ($request->supplierDelivers() === ListArticlesRequest::DELIVERS_OFF) {
            $query->where('supplier_delivers', false);
        }
        if ($request->phaseOut()) {
            $query->where('phase_out', true);
        }
        if ($request->status() === ListArticlesRequest::ARCHIVED) {
            $query->whereNotNull('archived_at');
        } elseif ($request->status() === ListArticlesRequest::ACTIVE) {
            $query->whereNull('archived_at');
        }
    }

    /**
     * The category and all categories below it. The tree of an organisation is small (about a hundred rows), so it
     * is walked in memory instead of with one sub-query per level.
     *
     * @return list<string>
     */
    public static function withDescendants(string $categoryId): array
    {
        $children = [];
        foreach (Category::query()->select(['id', 'parent_id'])->whereNotNull('parent_id')->get() as $category) {
            $children[(string) $category->parent_id][] = $category->id;
        }
        $found = [$categoryId];
        for ($index = 0; $index < count($found) && count($found) < 10000; $index++) {
            foreach ($children[$found[$index]] ?? [] as $childId) {
                $found[] = $childId;
            }
        }

        return $found;
    }
}
