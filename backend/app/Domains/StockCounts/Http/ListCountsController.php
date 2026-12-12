<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\Stock\Http\PageRequest;
use App\Domains\StockCounts\StockCount;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/stock-counts: the counts, newest first, with the totals stored at closing.
 */
final class ListCountsController
{
    public function __invoke(PageRequest $request): JsonResponse
    {
        $page = StockCount::query()
            ->select(['id', 'number', 'kind', 'status', 'reference_date', 'frozen_at', 'locations', 'threshold_cents', 'threshold_pct', 'note', 'summary', 'created_by_name', 'closed_at', 'closed_by_name', 'created_at'])
            ->orderByDesc('created_at')->orderByDesc('number')
            ->paginate(perPage: $request->perPage(), page: $request->pageNumber());

        $data = [];
        foreach ($page->items() as $count) {
            $data[] = [...CountData::count($count), 'totals' => $count->summary['totals'] ?? null];
        }

        return new JsonResponse(['data' => $data, 'total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage()]);
    }
}
