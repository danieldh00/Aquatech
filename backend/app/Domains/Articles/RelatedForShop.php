<?php

namespace App\Domains\Articles;

use App\Domains\Articles\Http\RelatedResponse;
use App\Domains\Webshop\Orders\WebOrder;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The "Past bij" and "Vaak samen besteld" suggestions of the product page (module gerelateerde-artikelen), for a set of
 * articles in a fixed number of queries. "Past bij" is the manual list of the article; "vaak samen besteld" is
 * calculated from the orders (not cancelled) and cached for an hour. Only articles the caller says are published are returned.
 */
final class RelatedForShop
{
    /** A pair must have been ordered together in at least this many different orders. */
    public const int MIN_ORDERS = 3;

    /** At most this many "vaak samen besteld" articles per article. */
    public const int MAX_TOGETHER = 4;

    /** At most this many articles per product page come from the "Past bij" lists of other articles (the shop shows 8). */
    public const int MAX_FITTED = 40;

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * The manual "Past bij" articles per article, in the chosen order.
     *
     * @param  list<string>  $articleIds
     * @param  array<string, true>  $published  ids of the published articles (a link to anything else is left out)
     * @return array<string, list<string>>
     */
    public function manual(array $articleIds, array $published): array
    {
        if ($articleIds === []) {
            return [];
        }
        $result = [];
        $links = ArticleRelated::query()->whereIn('article_id', $articleIds)->orderBy('sort')->get(['article_id', 'related_id']);
        foreach ($links as $link) {
            if (isset($published[$link->related_id]) && count($result[$link->article_id] ?? []) < RelatedResponse::MAX_LINKS) {
                $result[$link->article_id][] = $link->related_id;
            }
        }

        return $result;
    }

    /**
     * The other way round (TAK-0134): per article the articles that have it in their own "Past bij" list, by name. An article
     * that lists a pump as "Past bij" is shown on the product page of that pump. Only published articles are returned.
     *
     * @param  list<string>  $articleIds  the articles whose product pages show the result
     * @param  array<string, true>  $published
     * @return array<string, list<string>>
     */
    public function fittedBy(array $articleIds, array $published): array
    {
        if ($articleIds === []) {
            return [];
        }
        $result = [];
        $links = ArticleRelated::query()
            ->join('articles', 'articles.id', '=', 'article_related.article_id')
            ->whereIn('article_related.related_id', $articleIds)
            ->orderBy('articles.name')->orderBy('articles.code')
            ->get(['article_related.article_id', 'article_related.related_id']);
        foreach ($links as $link) {
            if (isset($published[$link->article_id]) && count($result[$link->related_id] ?? []) < self::MAX_FITTED) {
                $result[$link->related_id][] = $link->article_id;
            }
        }

        return $result;
    }

    /**
     * The articles most often ordered together with each article, most often first.
     *
     * @param  list<string>  $articleIds
     * @param  array<string, true>  $published
     * @return array<string, list<string>>
     */
    public function together(array $articleIds, array $published): array
    {
        if ($articleIds === []) {
            return [];
        }
        $pairs = Cache::remember('articles:bought-together:'.$this->tenancy->id(), 3600, fn (): array => $this->pairs());
        $result = [];
        foreach ($articleIds as $id) {
            foreach ($pairs[$id] ?? [] as $other) {
                if (isset($published[$other]) && count($result[$id] ?? []) < self::MAX_TOGETHER) {
                    $result[$id][] = $other;
                }
            }
        }

        return $result;
    }

    /**
     * Per article the other articles of the same orders, most orders first (more than MAX_TOGETHER, because some are not published).
     *
     * @return array<string, list<string>>
     */
    private function pairs(): array
    {
        $rows = DB::table('web_order_lines as a')
            ->join('web_order_lines as b', fn (JoinClause $join) => $join->on('a.web_order_id', '=', 'b.web_order_id')->whereColumn('a.article_id', '<>', 'b.article_id'))
            ->join('web_orders as o', 'o.id', '=', 'a.web_order_id')
            ->where('a.tenant_id', $this->tenancy->id())
            ->where('o.status', '<>', WebOrder::CANCELLED)
            ->groupBy('a.article_id', 'b.article_id')
            ->havingRaw('count(distinct a.web_order_id) >= ?', [self::MIN_ORDERS])
            ->orderByRaw('count(distinct a.web_order_id) desc')
            ->limit(20000)
            ->get(['a.article_id as base', 'b.article_id as other']);
        $result = [];
        foreach ($rows as $row) {
            if (is_string($row->base) && is_string($row->other) && count($result[$row->base] ?? []) < 3 * self::MAX_TOGETHER) {
                $result[$row->base][] = $row->other;
            }
        }

        return $result;
    }
}
