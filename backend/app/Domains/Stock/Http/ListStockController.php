<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\CostLayers;
use App\Domains\Stock\StockDirectory;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockOnDate;
use App\Domains\Stock\StockReservation;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * Artikelen > Voorraad: the articles with their stock, searched and paged on the server, with the KPI's (in stock,
 * below minimum, shortage and the value at purchase price by FIFO). A fixed number of queries per page.
 */
final class ListStockController
{
    public function __invoke(ListStockRequest $request, ArticleDirectory $articles, StockDirectory $stock, StockLedger $ledger, CostLayers $layers, StockOnDate $onDate): JsonResponse
    {
        if ($request->day() !== null) {
            return $this->atEndOf($request->day(), $request, $articles, $onDate);
        }
        $onlyIds = match ($request->show()) {
            ListStockRequest::IN_STOCK => $stock->withStock(),
            ListStockRequest::BELOW_MINIMUM => $stock->belowMinimum(),
            ListStockRequest::NO_SUPPLIER => $stock->belowMinimumWithoutSupplier(),
            ListStockRequest::SHORTAGE => $stock->shortage(),
            default => null,
        };
        $page = $articles->stockPage($request->search(), $onlyIds, $request->show() === ListStockRequest::ALL, $request->pageNumber(), $request->perPage());

        $ids = array_map(static fn (array $article): string => $article['id'], $page['data']);
        $levels = $ids === [] ? collect() : StockLevel::query()->select(['article_id', 'on_hand', 'min_qty', 'reorder_qty', 'location'])->whereIn('article_id', $ids)->get()->keyBy('article_id');
        $reserved = $ledger->reserved($ids);
        $values = $layers->valueByArticle($ids);

        $data = [];
        foreach ($page['data'] as $article) {
            $level = $levels->get($article['id']);
            $data[] = StockData::line($article, $level instanceof StockLevel ? $level : null, $reserved[$article['id']] ?? 0, $values[$article['id']] ?? null);
        }
        $total = $layers->totalValue();

        return new JsonResponse([
            'data' => $data,
            'total' => $page['total'],
            'page' => $request->pageNumber(),
            'per_page' => $request->perPage(),
            'kpis' => [
                'in_stock' => $articles->stockCount($stock->withStock()),
                'tracked' => $articles->trackedCount(),
                'reserving_orders' => (int) StockReservation::query()->whereNotNull('work_order_id')->distinct()->count('work_order_id'),
                'below_minimum' => $articles->stockCount($stock->belowMinimum()),
                'shortage' => $articles->stockCount($stock->shortage()),
                'value_cents' => $total['value_cents'],
                'unknown_quantity' => $total['unknown_quantity'],
                'unknown_articles' => $total['unknown_articles'],
            ],
        ]);
    }

    /**
     * The articles that had stock at the end of a day, archived ones included, with their value then.
     */
    private function atEndOf(CarbonImmutable $day, ListStockRequest $request, ArticleDirectory $articles, StockOnDate $onDate): JsonResponse
    {
        $until = StockOnDate::endOf($day);
        $page = $articles->stockPage($request->search(), $onDate->withStock($until), true, $request->pageNumber(), $request->perPage());
        $quantities = $onDate->quantities(array_column($page['data'], 'id'), $until);
        $values = $onDate->values($until);
        $data = [];
        foreach ($page['data'] as $article) {
            $data[] = StockData::then($article, $quantities[$article['id']] ?? 0, $values[$article['id']] ?? null);
        }

        // With a search the value is of the articles found, as in the Excel file and as the number of articles next to it.
        if ($request->search() !== '') {
            $values = array_intersect_key($values, array_flip($articles->stockIds($request->search(), $onDate->withStock($until), true)));
        }

        return new JsonResponse(['data' => $data, 'total' => $page['total'], 'page' => $request->pageNumber(), 'per_page' => $request->perPage(), 'date' => $day->format('Y-m-d'), 'kpis' => StockOnDate::total($values)]);
    }
}
