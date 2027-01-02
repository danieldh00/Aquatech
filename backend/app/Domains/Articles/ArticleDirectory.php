<?php

namespace App\Domains\Articles;

use App\Domains\Articles\Composition\ArticleComponent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Read-only view on the catalogue for other domains (webshop, later quotes and invoices). Plain arrays with the fields
 * they need, so no other domain queries the article tables or holds an article model (ADR 0023, modulegrenzen).
 *
 * The domain Stock reads code, name and unit, finds articles on code, pages through the stock articles and sets a new
 * purchase price through this service (ADR 0030); a changed purchase price makes the sale price follow the factor.
 *
 * @phpstan-type ArticleBrief array{id: string, code: string, name: string, unit: string, ean: string|null, is_group: bool, archived: bool, bookable: bool, phase_out: bool, stock_managed: bool, cost_price_cents: int|null}
 * @phpstan-type OrderableArticle array{id: string, code: string, name: string, unit: string, ean: string|null, group_id: string|null, sub_values: array<string, string>, vat_rate: int, sale_price_cents: int, business_price_cents: int|null, category_id: string|null, weight_grams: int|null, unit_content: string|null, stock_managed: bool, description: string, specifications: list<array{name: string, value: string}>, no_customer_discount: bool, sub_sort: int}
 * @phpstan-type ArticleGroupRow array{id: string, code: string, name: string, unit: string, options: list<array{name: string, values: list<string>}>, category_id: string|null, description: string}
 * @phpstan-type CategoryRow array{id: string, parent_id: string|null, name: string, level: int, sort: int}
 * @phpstan-type PackagingRow array{article_id: string, code: string, name: string, factor: int, sale_price_cents: int|null, business_price_cents: int|null, ean: string|null, audience: string, location: string}
 */
final class ArticleDirectory
{
    /** Columns of an orderable article. */
    private const array ARTICLE_COLUMNS = [
        'id', 'code', 'name', 'unit', 'ean', 'group_id', 'sub_values', 'vat_rate', 'sale_price_cents', 'business_price_cents',
        'category_id', 'weight_grams', 'unit_content', 'stock_managed', 'description', 'specifications', 'no_customer_discount', 'sub_sort',
    ];

    /** The stock display of an article that is phased out: always the quantity with "Uitlopend" (Melding: TAK-0589). */
    public const string PHASE_OUT = 'uitlopend';

    /** Whether this organisation has any article yet (the take-over of old orders waits for them). */
    public function any(): bool
    {
        return Article::query()->exists();
    }

    /**
     * Ids of all articles of this organisation (archived ones too), for a take-over that links old rows by id.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        return array_values(array_filter(Article::query()->pluck('id')->all(), is_string(...)));
    }

    /**
     * Weight in grams per article, also of archived or not orderable ones; articles without a weight are left out.
     *
     * @param  list<string>  $articleIds
     * @return array<string, int>
     */
    public function weights(array $articleIds): array
    {
        $weights = [];
        foreach (Article::query()->select(['id', 'weight_grams'])->whereIn('id', $articleIds)->whereNotNull('weight_grams')->get() as $article) {
            $weights[$article->id] = (int) $article->weight_grams;
        }

        return $weights;
    }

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
     * Id and description of the artikelgroep of a sub-article, or null for an article without one.
     *
     * @return array{id: string, description: string}|null
     */
    public function groupOf(string $articleId): ?array
    {
        $group = Article::query()->select(['id', 'description'])
            ->whereIn('id', Article::query()->select('group_id')->whereKey($articleId)->whereNotNull('group_id'))->first();

        return $group === null ? null : ['id' => $group->id, 'description' => (string) $group->description];
    }

    /**
     * Active articles without group and without sale price (they are not orderable, but they are in stock lists).
     *
     * @return list<array{id: string, code: string, name: string, unit: string, vat_rate: int, stock_managed: bool}>
     */
    public function unpriced(): array
    {
        $rows = [];
        foreach (Article::query()->select(['id', 'code', 'name', 'unit', 'vat_rate', 'stock_managed'])->where('is_group', false)->whereNull('archived_at')
            ->whereNull('sale_price_cents')->orderBy('name')->orderBy('code')->get() as $article) {
            $rows[] = ['id' => $article->id, 'code' => $article->code, 'name' => $article->name, 'unit' => $article->unit, 'vat_rate' => $article->vat_rate, 'stock_managed' => (bool) $article->stock_managed];
        }

        return $rows;
    }

    /**
     * Active articles that can be sold: no group, not archived, with a sale price. Optionally only these ids or codes,
     * or only the sub-items of these article groups. Codes match without regard to capitals; the row has the code as stored.
     *
     * @param  list<string>|null  $ids
     * @param  list<string>|null  $codes
     * @param  list<string>|null  $groupIds
     * @return list<OrderableArticle>
     */
    public function orderable(?array $ids = null, ?array $codes = null, ?array $groupIds = null): array
    {
        if ($ids === [] || $codes === [] || $groupIds === []) {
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
            $query->whereIn(DB::raw('upper(code)'), array_values(array_unique(array_map(mb_strtoupper(...), $codes))));
        }
        if ($groupIds !== null) {
            $query->whereIn('group_id', $groupIds);
        }
        $rows = [];
        foreach ($query->orderByRaw('CASE WHEN sub_sort = 0 THEN 1 ELSE 0 END')->orderBy('sub_sort')->orderBy('name')->orderBy('code')->get() as $article) {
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
                'no_customer_discount' => (bool) $article->no_customer_discount,
                'sub_sort' => (int) $article->sub_sort,
            ];
        }

        return $rows;
    }

    /**
     * The articles behind old numbers (`article_aliases`), whatever the capitals.
     *
     * @param  list<string>  $codes
     * @return array<string, string> the article id by the old number in capitals
     */
    public function idsByOldNumber(array $codes): array
    {
        $ids = [];
        foreach ($codes === [] ? [] : ArticleAlias::query()->select(['article_id', 'alias'])->whereIn(DB::raw('upper(alias)'), array_map(mb_strtoupper(...), $codes))->get() as $alias) {
            $ids[mb_strtoupper($alias->alias)] = $alias->article_id;
        }

        return $ids;
    }

    /**
     * The article whose code or old number is the end of a shop address (`slang-16-mm-old-16` ends with `OLD.16`), also
     * when the shop does not show it; the longest one wins, and a code of now wins from an old number.
     *
     * @return string|null the article id
     */
    public function idByAddressEnd(string $slug): ?string
    {
        $words = array_slice(explode('-', $slug), -40);
        $ends = array_values(array_filter(array_map(static fn (int $from): string => implode('-', array_slice($words, $from)), array_keys($words)), static fn (string $end): bool => $end !== ''));
        $code = "trim(both '-' from regexp_replace(lower(code), '[^a-z0-9]+', '-', 'g'))";
        $alias = "trim(both '-' from regexp_replace(lower(alias), '[^a-z0-9]+', '-', 'g'))";
        $candidates = [
            Article::query()->select('id as article_id')->selectRaw('length('.$code.') as size')->whereIn(DB::raw($code), $ends)->orderByDesc('size')->orderBy('id')->toBase()->first(),
            ArticleAlias::query()->select('article_id')->selectRaw('length('.$alias.') as size')->where('kind', 'oud')->whereIn(DB::raw($alias), $ends)->orderByDesc('size')->orderBy('id')->toBase()->first(),
        ];
        $found = null;
        $longest = 0;
        foreach ($candidates as $row) {
            if ($row !== null && is_string($row->article_id) && is_int($row->size) && $row->size > $longest) {
                $found = $row->article_id;
                $longest = $row->size;
            }
        }

        return $found;
    }

    /**
     * Where an article that was phased out and archived for that reason belonged (Melding: TAK-0589).
     *
     * @return array{group_id: string|null, categories: list<string>}|null the names from its own category up; null for any other article
     */
    public function phasedOut(string $id): ?array
    {
        $article = Article::query()->select(['id', 'group_id', 'category_id'])->whereNotNull('archived_at')->where('phase_out_archived', true)->find($id);
        if ($article === null) {
            return null;
        }
        $names = [];
        $categoryId = $article->category_id ?? Article::query()->whereKey($article->group_id)->value('category_id');
        for ($depth = 0; is_string($categoryId) && $depth < 3; $depth++) {
            $category = Category::query()->select(['id', 'parent_id', 'name'])->find($categoryId);
            if ($category !== null) {
                $names[] = $category->name;
            }
            $categoryId = $category?->parent_id;
        }

        return ['group_id' => $article->group_id, 'categories' => $names];
    }

    /**
     * How the shop shows the stock of the articles (Melding: TAK-0011): the own setting, or for `auto` that of the
     * article group the sub-article belongs to.
     *
     * @param  list<string>  $ids
     * @return array<string, array{display: string, days: int|null, days_min: int|null}>
     */
    public function stockDisplays(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $articles = Article::query()->select(['id', 'group_id', 'stock_display', 'stock_display_days', 'stock_display_days_min', 'phase_out'])->whereIn('id', $ids)->get();
        $groupIds = $articles->pluck('group_id')->filter(fn ($groupId): bool => is_string($groupId))->unique()->values()->all();
        /** @var array<string, Article> $groups */
        $groups = $groupIds === [] ? [] : Article::query()->select(['id', 'stock_display', 'stock_display_days', 'stock_display_days_min'])->whereIn('id', $groupIds)->get()->keyBy('id')->all();
        $result = [];
        foreach ($articles as $article) {
            $source = $article;
            if ($article->stock_display === 'auto' && $article->group_id !== null) {
                $group = $groups[$article->group_id] ?? null;
                if ($group instanceof Article) {
                    $source = $group;
                }
            }
            // What is left is all there is, so no other text and no delivery time may stand there (Melding: TAK-0589). Only what
            // staff blocked for sale stays blocked.
            $result[$article->id] = $article->phase_out && $source->stock_display !== 'niet_leverbaar'
                ? ['display' => self::PHASE_OUT, 'days' => null, 'days_min' => null]
                : ['display' => $source->stock_display, 'days' => $source->stock_display_days, 'days_min' => $source->stock_display_days === null ? null : min($source->stock_display_days_min ?? $source->stock_display_days, $source->stock_display_days)];
        }

        return $result;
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
            ->select(['article_id', 'code', 'name', 'factor', 'sale_price_cents', 'business_price_cents', 'ean', 'audience', 'location'])
            ->where('active', true)->whereIn('article_id', $articleIds)
            ->orderBy('factor')->orderBy('code')->get();
        foreach ($packagings as $packaging) {
            $rows[] = [
                'article_id' => $packaging->article_id, 'code' => $packaging->code, 'name' => $packaging->name, 'factor' => $packaging->factor,
                'sale_price_cents' => $packaging->sale_price_cents, 'business_price_cents' => $packaging->business_price_cents,
                'ean' => $packaging->ean, 'audience' => $packaging->audience, 'location' => $packaging->location,
            ];
        }

        return $rows;
    }

    /**
     * How many base units each packaging of these articles holds, also of one that is switched off meanwhile.
     *
     * @param  list<string>  $articleIds
     * @return array<string, array<string, int>> article id => packaging code => factor
     */
    public function packagingFactors(array $articleIds): array
    {
        $factors = [];
        foreach ($articleIds === [] ? [] : ArticlePackaging::query()->select(['article_id', 'code', 'factor'])->whereIn('article_id', $articleIds)->get() as $packaging) {
            $factors[$packaging->article_id][mb_strtoupper($packaging->code)] = $packaging->factor;
        }

        return $factors;
    }

    /**
     * The name of the main category (level 1) per article, for sorting a picking list; a sub-article follows its group
     * when it has no category of its own. Articles without a category are left out.
     *
     * @param  list<string>  $articleIds
     * @return array<string, string>
     */
    public function mainCategoryNames(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $articles = Article::query()->select(['id', 'group_id', 'category_id'])->whereIn('id', $articleIds)->get();
        $groupIds = array_values(array_unique(array_filter($articles->pluck('group_id')->all(), 'is_string')));
        $groupCategory = $groupIds === [] ? [] : Article::query()->whereIn('id', $groupIds)->pluck('category_id', 'id')->all();
        $categories = $this->categories();
        $names = [];
        foreach ($articles as $article) {
            $categoryId = $article->category_id ?? ($article->group_id === null ? null : ($groupCategory[$article->group_id] ?? null));
            for ($depth = 0; is_string($categoryId) && isset($categories[$categoryId]) && $depth < Category::MAX_LEVEL; $depth++) {
                $parent = $categories[$categoryId]['parent_id'];
                if ($parent === null || ! isset($categories[$parent])) {
                    $names[$article->id] = $categories[$categoryId]['name'];
                    break;
                }
                $categoryId = $parent;
            }
        }

        return $names;
    }

    /**
     * Delivery terms of these articles for the webshop (ADR 0093): the rules that apply (the article's own, otherwise
     * those of its article group; empty = none, the category may still have rules), the own lead time (first the one of "In
     * nalevering", which the shop shows at the article; Melding: TAK-0633) and the lead time
     * of the supplier (preferred supplier first, then the shortest), and the category for the category rules (the
     * article's own, otherwise that of its group). A fixed number of queries, whatever the number of articles.
     *
     * @param  list<string>  $articleIds
     * @return array<string, array{category_id: string|null, rules: list<array{method: string, min_qty: int, max_qty: int|null}>, lead_days: array{min: int, max: int}|null, supplier_lead_days: int|null}>
     */
    public function deliveryTerms(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $articles = Article::query()->select(['id', 'group_id', 'category_id', 'delivery_rules', 'lead_days_min', 'lead_days_max'])->whereIn('id', $articleIds)->get();
        $groupIds = array_values(array_unique(array_filter($articles->pluck('group_id')->all(), 'is_string')));
        $groupRules = [];
        $groupCategory = [];
        if ($groupIds !== []) {
            foreach (Article::query()->select(['id', 'category_id', 'delivery_rules'])->whereIn('id', $groupIds)->get() as $group) {
                $groupRules[$group->id] = DeliveryRules::clean($group->delivery_rules);
                $groupCategory[$group->id] = $group->category_id;
            }
        }
        $supplierDays = [];
        $links = ArticleSupplier::query()->select(['article_id', 'lead_days', 'preferred'])
            ->whereIn('article_id', $articleIds)->whereNotNull('lead_days')
            ->orderByDesc('preferred')->orderBy('lead_days')->get();
        foreach ($links as $link) {
            $supplierDays[$link->article_id] ??= $link->lead_days;
        }

        $displays = $this->stockDisplays($articleIds);
        $terms = [];
        foreach ($articles as $article) {
            $display = $displays[$article->id] ?? null;
            $own = DeliveryRules::clean($article->delivery_rules);
            $terms[$article->id] = [
                'category_id' => $article->category_id ?? ($groupCategory[$article->group_id ?? ''] ?? null),
                'rules' => $own !== [] ? $own : ($groupRules[$article->group_id ?? ''] ?? []),
                'lead_days' => $display !== null && $display['display'] === 'nalevering' && $display['days'] !== null ? ['min' => $display['days_min'] ?? $display['days'], 'max' => $display['days']]
                    : ($article->lead_days_min === null || $article->lead_days_max === null ? null : ['min' => $article->lead_days_min, 'max' => $article->lead_days_max]),
                'supplier_lead_days' => $supplierDays[$article->id] ?? null,
            ];
        }

        return $terms;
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

    private const array COLUMNS = ['id', 'code', 'name', 'unit', 'ean', 'is_group', 'archived_at', 'phase_out', 'phase_out_archived', 'stock_managed', 'cost_price_cents'];

    public function __construct(private readonly PriceFactors $prices) {}

    /**
     * One article, or null when it does not exist in this organisation.
     *
     * @return ArticleBrief|null
     */
    public function find(string $id): ?array
    {
        $article = Article::query()->select(self::COLUMNS)->whereKey($id)->first();

        return $article === null ? null : self::brief($article);
    }

    /**
     * Ids of the articles with this EAN (exact match on the indexed column, also in capitals and with or without the 0 in front of a UPC); a scan at the goods receipt finds order lines through it.
     *
     * @return list<string>
     */
    public function idsByEan(string $ean): array
    {
        if ($ean === '') {
            return [];
        }

        return array_values(array_filter(Article::query()->whereIn('ean', array_unique([...Ean::forms($ean), mb_strtoupper($ean)]))->pluck('id')->all(), is_string(...)));
    }

    /**
     * The given articles by id (unknown ids are left out).
     *
     * @param  list<string>  $ids
     * @return array<string, ArticleBrief>
     */
    public function byIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $found = [];
        foreach (Article::query()->select(self::COLUMNS)->whereIn('id', array_values(array_unique($ids)))->get() as $article) {
            $found[$article->id] = self::brief($article);
        }

        return $found;
    }

    /**
     * The given articles by code, without regard to capitals; the key is the code in capitals. An old number of an
     * article (alias) finds it too, unless another article has that code.
     *
     * @param  list<string>  $codes
     * @return array<string, ArticleBrief>
     */
    public function byCodes(array $codes): array
    {
        $upper = array_values(array_unique(array_map(mb_strtoupper(...), $codes)));
        if ($upper === []) {
            return [];
        }
        $found = [];
        foreach (Article::query()->select(self::COLUMNS)->whereIn(DB::raw('upper(code)'), $upper)->get() as $article) {
            $found[mb_strtoupper($article->code)] = self::brief($article);
        }
        $missing = array_values(array_diff($upper, array_keys($found)));
        if ($missing !== []) {
            $aliases = ArticleAlias::query()->select(['article_id', 'alias'])->whereIn(DB::raw('upper(alias)'), $missing)->get();
            $articles = $this->byIds(array_values(array_map(static fn (ArticleAlias $alias): string => $alias->article_id, $aliases->all())));
            foreach ($aliases as $alias) {
                if (isset($articles[$alias->article_id])) {
                    $found[mb_strtoupper($alias->alias)] = $articles[$alias->article_id];
                }
            }
        }

        return $found;
    }

    /**
     * A page of articles that can hold stock (no article groups), on code. Search on code, name, EAN and old number.
     * $onlyIds limits to the ids a subquery of the calling domain selects (for example "below the minimum").
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>|QueryBuilder|null  $onlyIds
     * @param  list<string>|null  $categoryIds  also a sub-article without a category of its own whose article group is in one of these
     * @return array{data: list<ArticleBrief>, total: int}
     */
    public function stockPage(string $search, Builder|QueryBuilder|null $onlyIds, bool $withArchived, int $page, int $perPage, ?array $categoryIds = null): array
    {
        $query = $this->stockArticles($search, $onlyIds, $withArchived, $categoryIds);
        /** @var LengthAwarePaginator<int, Article> $result */
        $result = $query->orderBy('code')->orderBy('id')->paginate(perPage: $perPage, page: $page);
        $data = [];
        foreach ($result->items() as $article) {
            $data[] = self::brief($article);
        }

        return ['data' => $data, 'total' => $result->total()];
    }

    /**
     * The ids of all articles of stockPage().
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>|QueryBuilder|null  $onlyIds
     * @param  list<string>|null  $categoryIds  also a sub-article without a category of its own whose article group is in one of these
     * @return list<string>
     */
    public function stockIds(string $search, Builder|QueryBuilder|null $onlyIds, bool $withArchived, ?array $categoryIds = null): array
    {
        return array_values(array_filter($this->stockArticles($search, $onlyIds, $withArchived, $categoryIds)->pluck('id')->all(), is_string(...)));
    }

    /**
     * The articles of stockPage() as a subquery of ids.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>|QueryBuilder|null  $onlyIds
     * @param  list<string>|null  $categoryIds  also a sub-article without a category of its own whose article group is in one of these
     * @return Builder<Article>
     */
    public function stockSelection(string $search, Builder|QueryBuilder|null $onlyIds, bool $withArchived, ?array $categoryIds = null): Builder
    {
        return $this->stockArticles($search, $onlyIds, $withArchived, $categoryIds)->select('id');
    }

    /** The number of active articles (no article groups), stock-managed or not: the "artikelen op voorraad" tile, like the old list. */
    public function trackedCount(): int
    {
        return Article::query()->where('is_group', false)->whereNull('archived_at')->count();
    }

    /**
     * The number of active articles (no article groups) among the ids a subquery of the calling domain selects.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>|QueryBuilder  $onlyIds
     */
    public function stockCount(Builder|QueryBuilder $onlyIds): int
    {
        return $this->stockArticles('', $onlyIds, false)->count();
    }

    /**
     * All articles that a stock count covers: no article groups, stock managed; archived ones only when $alsoIds
     * selects them (for example: archived but still in stock).
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>|QueryBuilder  $alsoIds
     * @return list<ArticleBrief>
     */
    public function countable(Builder|QueryBuilder $alsoIds): array
    {
        $articles = Article::query()->select(self::COLUMNS)
            ->where('is_group', false)
            ->where('stock_managed', true)
            ->where(fn (Builder $active) => $active->whereNull('archived_at')->orWhereIn('id', $alsoIds))
            ->orderBy('code')
            ->get();

        return array_values(array_map(self::brief(...), $articles->all()));
    }

    /**
     * Ids of the articles in these categories (and the ones below them) and/or linked to this supplier (Melding:
     * TAK-0322: a count of one category); a sub-article without a category counts in that of its article group. No filter
     * gives every id.
     *
     * @param  list<string>  $categoryIds
     * @return list<string>
     */
    public function idsOf(array $categoryIds, ?string $supplierId): array
    {
        $query = Article::query()->where('is_group', false);
        $wanted = CategoryScope::withChildren($categoryIds);
        if ($wanted !== null) {
            $query->ownOrOfGroup('category_id', $wanted);
        }
        if ($supplierId !== null) {
            $query->whereIn('id', ArticleSupplier::query()->where('supplier_id', $supplierId)->select('article_id'));
        }

        return array_values(array_filter($query->pluck('id')->all(), is_string(...)));
    }

    /**
     * Ids by name of the articles that can be sold in this category and the ones below it; a sub-article without a category
     * counts in that of its article group.
     *
     * @return list<string>
     */
    public function sellableIn(string $categoryId, int $limit): array
    {
        $wanted = CategoryScope::withChildren([$categoryId]) ?? [];
        $query = Article::query()->where('is_group', false)->whereNull('archived_at')->whereNotNull('sale_price_cents')
            ->ownOrOfGroup('category_id', $wanted);

        return array_values(array_filter($query->orderBy('name')->orderBy('code')->limit($limit)->pluck('id')->all(), is_string(...)));
    }

    /**
     * Per article which of $targets are in its "Past bij" list. The list is kept on the article group or a loose article, so
     * a sub-article follows its group on both sides.
     *
     * @param  list<string>  $articleIds
     * @param  list<string>  $targets
     * @return array<string, list<string>>
     */
    public function fitting(array $articleIds, array $targets): array
    {
        if ($articleIds === [] || $targets === []) {
            return [];
        }
        $groups = [];
        foreach (Article::query()->whereIn('id', [...$articleIds, ...$targets])->get(['id', 'group_id']) as $article) {
            $groups[$article->id] = $article->group_id ?? $article->id;
        }
        $links = [];
        foreach (ArticleRelated::query()->whereIn('article_id', array_values(array_unique($groups)))->get(['article_id', 'related_id']) as $link) {
            $links[$link->article_id][$link->related_id] = true;
        }
        $fits = [];
        foreach ($articleIds as $id) {
            foreach ($targets as $target) {
                if (isset($groups[$id], $groups[$target], $links[$groups[$id]][$groups[$target]])) {
                    $fits[$id][] = $target;
                }
            }
        }

        return $fits;
    }

    /**
     * Sets the internal transport cost per unit of an article (Melding: TAK-0007): only recorded, it changes no price.
     * Call inside the transaction of the caller.
     */
    public function setTransportCost(string $id, int $cents): void
    {
        Article::query()->whereKey($id)->where('is_group', false)->update(['transport_cost_cents' => max(0, $cents)]);
    }

    /**
     * Sets a new purchase price of an article; a sale price that follows the factor follows in the same call (audit
     * per changed price). Call inside the transaction of the caller.
     */
    public function setCostPrice(string $id, int $cents, ?string $actorId, string $source): void
    {
        $old = Article::query()->whereKey($id)->value('cost_price_cents');
        // The cost price of a composed product is the sum of its parts (Melding: TAK-0373), never a typed price.
        $changed = Article::query()->whereKey($id)->where('is_group', false)
            ->whereNotIn('id', ArticleComponent::query()->select('article_id'))
            ->where(fn (Builder $other) => $other->whereNull('cost_price_cents')->orWhere('cost_price_cents', '<>', $cents))
            ->update(['cost_price_cents' => $cents]);
        if ($changed > 0) {
            ArticleCostHistory::note($id, is_int($old) ? $old : null, $cents, $source, $actorId);
            $this->prices->reprice($actorId, $source, [$id]);
        }
    }

    /**
     * Ids of the articles that match a search in a stock list (code, name, EAN, old number), archived ones included, as a subquery.
     *
     * @return Builder<Article>
     */
    public function stockSearch(string $search): Builder
    {
        return $this->stockArticles($search, null, true)->select('id');
    }

    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>|QueryBuilder|null  $onlyIds
     * @param  list<string>|null  $categoryIds  also a sub-article without a category of its own whose article group is in one of these
     * @return Builder<Article>
     */
    private function stockArticles(string $search, Builder|QueryBuilder|null $onlyIds, bool $withArchived, ?array $categoryIds = null): Builder
    {
        $query = Article::query()->select(self::COLUMNS)->where('is_group', false);
        if (! $withArchived) {
            $query->whereNull('archived_at');
        }
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $aliases = ArticleAlias::query()->select('article_id')->whereLike('alias', $pattern);
            $query->where(fn (Builder $match) => $match->whereLike('code', $pattern)->orWhereLike('name', $pattern)
                ->orWhereIn('ean', Ean::forms($search))->orWhereIn('id', $aliases));
        }
        if ($categoryIds !== null) {
            $query->ownOrOfGroup('category_id', $categoryIds);
        }
        if ($onlyIds !== null) {
            $query->whereIn('id', $onlyIds);
        }

        return $query;
    }

    /**
     * @return ArticleBrief
     */
    private static function brief(Article $article): array
    {
        return [
            'id' => $article->id,
            'code' => $article->code,
            'name' => $article->name,
            'unit' => $article->unit,
            'ean' => $article->ean,
            'is_group' => $article->is_group,
            'archived' => $article->archived_at !== null,
            'bookable' => $article->isBookable(),
            'phase_out' => $article->phase_out,
            'stock_managed' => $article->stock_managed,
            'cost_price_cents' => $article->cost_price_cents,
        ];
    }
}
