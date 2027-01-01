<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Bulk\BulkPrices;
use App\Domains\Stock\StockDirectory;
use Illuminate\Http\JsonResponse;

/**
 * The articles that match the filters of the list, as id, code, name, price, group flag and main product only, for "select everything within the
 * filter" before a bulk action (TAK-0092). At most BulkPrices::MAX; `total` says how many match, so the screen can
 * tell when the selection is cut off.
 */
final class ListArticleIdsController
{
    public function __invoke(ListArticlesRequest $request, StockDirectory $stock): JsonResponse
    {
        $query = Article::query()->select(['id', 'code', 'name', 'sale_price_cents', 'is_group', 'group_id']);
        ArticleListFilter::apply($query, $request, $stock);
        $total = (clone $query)->count();
        $rows = $query->orderBy('code')->orderBy('id')->limit(BulkPrices::MAX)->get();
        $data = [];
        foreach ($rows as $row) {
            $data[] = ['id' => $row->id, 'code' => $row->code, 'name' => $row->name, 'sale_price_cents' => $row->sale_price_cents, 'is_group' => $row->is_group, 'group_id' => $row->group_id];
        }

        return new JsonResponse(['data' => $data, 'total' => $total, 'max' => BulkPrices::MAX]);
    }
}
