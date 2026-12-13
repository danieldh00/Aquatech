<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\StockCounts\StockCount;
use App\Domains\StockCounts\StockCountLine;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/stock-counts/open: the running count for counters, with per location how many lines there are, how many are still open and how many must be counted again.
 * No quantities or prices. `data` is null when no count runs.
 */
final class OpenCountController
{
    public function __invoke(): JsonResponse
    {
        $count = StockCount::query()->select(['id', 'number', 'kind', 'reference_date'])->where('status', StockCount::COUNTING)->first();
        if ($count === null) {
            return new JsonResponse(['data' => null]);
        }
        $locations = $count->lines()->toBase()
            ->selectRaw('location, count(*) as lines, count(*) filter (where status <> ?) as open, count(*) filter (where status = ?) as recount', [StockCountLine::COUNTED, StockCountLine::RECOUNT])
            ->groupBy('location')->orderBy('location')->get()
            ->map(static fn (\stdClass $row): array => [
                'location' => is_string($row->location) ? $row->location : '',
                'lines' => is_numeric($row->lines) ? (int) $row->lines : 0,
                'open' => is_numeric($row->open) ? (int) $row->open : 0,
                'recount' => is_numeric($row->recount) ? (int) $row->recount : 0,
            ])->values()->all();

        return new JsonResponse(['data' => [
            'id' => $count->id,
            'number' => $count->number,
            'kind' => $count->kind,
            'reference_date' => $count->reference_date->toDateString(),
            'locations' => $locations,
        ]]);
    }
}
