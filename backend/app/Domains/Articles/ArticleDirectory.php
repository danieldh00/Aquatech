<?php

namespace App\Domains\Articles;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * What other domains may know about articles (ADR 0023, 0030): the domain Stock reads code, name and unit, finds
 * articles on code, pages through the stock articles and sets a new purchase price through this service, never
 * through the models. A changed purchase price makes the sale price follow the factor in the same call.
 *
 * @phpstan-type ArticleBrief array{id: string, code: string, name: string, unit: string, ean: string|null, is_group: bool, archived: bool, stock_managed: bool, cost_price_cents: int|null}
 */
final class ArticleDirectory
{
    private const array COLUMNS = ['id', 'code', 'name', 'unit', 'ean', 'is_group', 'archived_at', 'stock_managed', 'cost_price_cents'];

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
     * @return array{data: list<ArticleBrief>, total: int}
     */
    public function stockPage(string $search, Builder|QueryBuilder|null $onlyIds, bool $withArchived, int $page, int $perPage): array
    {
        $query = $this->stockArticles($search, $onlyIds, $withArchived);
        /** @var LengthAwarePaginator<int, Article> $result */
        $result = $query->orderBy('code')->orderBy('id')->paginate(perPage: $perPage, page: $page);
        $data = [];
        foreach ($result->items() as $article) {
            $data[] = self::brief($article);
        }

        return ['data' => $data, 'total' => $result->total()];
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
     * Sets a new purchase price of an article; a sale price that follows the factor follows in the same call (audit
     * per changed price). Call inside the transaction of the caller.
     */
    public function setCostPrice(string $id, int $cents, ?string $actorId, string $source): void
    {
        $changed = Article::query()->whereKey($id)->where('is_group', false)
            ->where(fn (Builder $other) => $other->whereNull('cost_price_cents')->orWhere('cost_price_cents', '<>', $cents))
            ->update(['cost_price_cents' => $cents]);
        if ($changed > 0) {
            $this->prices->reprice($actorId, $source, [$id]);
        }
    }

    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>|QueryBuilder|null  $onlyIds
     * @return Builder<Article>
     */
    private function stockArticles(string $search, Builder|QueryBuilder|null $onlyIds, bool $withArchived): Builder
    {
        $query = Article::query()->select(self::COLUMNS)->where('is_group', false);
        if (! $withArchived) {
            $query->whereNull('archived_at');
        }
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $aliases = ArticleAlias::query()->select('article_id')->whereLike('alias', $pattern);
            $query->where(fn (Builder $match) => $match->whereLike('code', $pattern)->orWhereLike('name', $pattern)
                ->orWhere('ean', $search)->orWhereIn('id', $aliases));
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
            'stock_managed' => $article->stock_managed,
            'cost_price_cents' => $article->cost_price_cents,
        ];
    }
}
