<?php

namespace App\Domains\Articles;

/**
 * Read-only view on the catalogue for other domains (webshop, later quotes and invoices). Plain arrays with the fields
 * they need, so no other domain queries the article tables or holds an article model (ADR 0023, modulegrenzen).
 *
 * @phpstan-type OrderableArticle array{id: string, code: string, name: string, unit: string, ean: string|null, group_id: string|null, sub_values: array<string, string>, vat_rate: int, sale_price_cents: int, business_price_cents: int|null, category_id: string|null, weight_grams: int|null, unit_content: string|null, stock_managed: bool, description: string, specifications: list<array{name: string, value: string}>}
 * @phpstan-type ArticleGroupRow array{id: string, code: string, name: string, unit: string, options: list<array{name: string, values: list<string>}>, category_id: string|null, description: string}
 * @phpstan-type CategoryRow array{id: string, parent_id: string|null, name: string, level: int, sort: int}
 * @phpstan-type PackagingRow array{article_id: string, code: string, name: string, factor: int, sale_price_cents: int|null, business_price_cents: int|null, ean: string|null, audience: string}
 */
final class ArticleDirectory
{
    /** Columns of an orderable article. */
    private const array ARTICLE_COLUMNS = [
        'id', 'code', 'name', 'unit', 'ean', 'group_id', 'sub_values', 'vat_rate', 'sale_price_cents', 'business_price_cents',
        'category_id', 'weight_grams', 'unit_content', 'stock_managed', 'description', 'specifications',
    ];

    public function exists(string $articleId): bool
    {
        return Article::query()->whereKey($articleId)->exists();
    }

    /**
     * Code of an article, or null when it does not exist in the organisation.
     */
    public function codeOf(string $articleId): ?string
    {
        $code = Article::query()->whereKey($articleId)->value('code');

        return is_string($code) ? $code : null;
    }

    /**
     * Active articles that can be sold: no group, not archived, with a sale price. Optionally only these ids or codes.
     *
     * @param  list<string>|null  $ids
     * @param  list<string>|null  $codes
     * @return list<OrderableArticle>
     */
    public function orderable(?array $ids = null, ?array $codes = null): array
    {
        if ($ids === [] || $codes === []) {
            return [];
        }
        $query = Article::query()->select(self::ARTICLE_COLUMNS)
            ->where('is_group', false)
            ->whereNull('archived_at')
            ->whereNotNull('sale_price_cents');
        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }
        if ($codes !== null) {
            $query->whereIn('code', $codes);
        }
        $rows = [];
        foreach ($query->orderBy('name')->orderBy('code')->get() as $article) {
            $rows[] = [
                'id' => $article->id,
                'code' => $article->code,
                'name' => $article->name,
                'unit' => $article->unit,
                'ean' => $article->ean,
                'group_id' => $article->group_id,
                'sub_values' => $article->sub_values,
                'vat_rate' => $article->vat_rate,
                'sale_price_cents' => (int) $article->sale_price_cents,
                'business_price_cents' => $article->business_price_cents,
                'category_id' => $article->category_id,
                'weight_grams' => $article->weight_grams,
                'unit_content' => $article->unit_content,
                'stock_managed' => $article->stock_managed,
                'description' => $article->description,
                'specifications' => $article->specifications,
            ];
        }

        return $rows;
    }

    /**
     * Article groups (not archived) by id.
     *
     * @param  list<string>  $ids
     * @return array<string, ArticleGroupRow>
     */
    public function groups(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $groups = [];
        $rows = Article::query()->select(['id', 'code', 'name', 'unit', 'options', 'category_id', 'description'])
            ->where('is_group', true)->whereNull('archived_at')->whereIn('id', $ids)->get();
        foreach ($rows as $group) {
            $groups[$group->id] = [
                'id' => $group->id, 'code' => $group->code, 'name' => $group->name, 'unit' => $group->unit,
                'options' => $group->options, 'category_id' => $group->category_id, 'description' => $group->description,
            ];
        }

        return $groups;
    }

    /**
     * Every category with its parent (also archived ones, so a discount on a parent can still be found).
     *
     * @return array<string, CategoryRow>
     */
    public function categories(): array
    {
        $categories = [];
        foreach (Category::query()->select(['id', 'parent_id', 'name', 'level', 'sort'])->orderBy('level')->orderBy('sort')->orderBy('name')->get() as $category) {
            $categories[$category->id] = [
                'id' => $category->id, 'parent_id' => $category->parent_id, 'name' => $category->name,
                'level' => $category->level, 'sort' => $category->sort,
            ];
        }

        return $categories;
    }

    /**
     * Active packagings of these articles.
     *
     * @param  list<string>  $articleIds
     * @return list<PackagingRow>
     */
    public function packagings(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $rows = [];
        $packagings = ArticlePackaging::query()
            ->select(['article_id', 'code', 'name', 'factor', 'sale_price_cents', 'business_price_cents', 'ean', 'audience'])
            ->where('active', true)->whereIn('article_id', $articleIds)
            ->orderBy('factor')->orderBy('code')->get();
        foreach ($packagings as $packaging) {
            $rows[] = [
                'article_id' => $packaging->article_id, 'code' => $packaging->code, 'name' => $packaging->name, 'factor' => $packaging->factor,
                'sale_price_cents' => $packaging->sale_price_cents, 'business_price_cents' => $packaging->business_price_cents,
                'ean' => $packaging->ean, 'audience' => $packaging->audience,
            ];
        }

        return $rows;
    }

    /**
     * Old numbers and EANs of suppliers, per article id (for searching in the shop).
     *
     * @param  list<string>  $articleIds
     * @return array<string, list<string>>
     */
    public function aliases(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $map = [];
        foreach (ArticleAlias::query()->select(['article_id', 'alias'])->whereIn('article_id', $articleIds)->orderBy('alias')->get() as $alias) {
            $map[$alias->article_id][] = $alias->alias;
        }

        return $map;
    }
}
