<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\StockCounts\StockCountLine;
use App\Domains\StockCounts\StockCounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/stock-counts/{count}/lines: the lines for the manager with expected quantity, difference and value. The
 * difference of a running count is computed live, so the filter on differences runs after computing.
 */
final class ListCountLinesController
{
    public function __invoke(ListCountLinesRequest $request, string $count, StockCounts $counts): JsonResponse
    {
        $found = CountLookup::count($count);
        $query = $found->lines()->orderBy('location')->orderBy('code');
        if ($request->location() !== null) {
            $query->where('location', $request->location());
        }
        $search = $request->search();
        if ($search !== '') {
            $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
            $query->where(
                /** @param Builder<StockCountLine> $where */
                static function (Builder $where) use ($like): void {
                    $where->whereRaw('lower(code) like ?', [$like])->orWhereRaw('lower(name) like ?', [$like]);
                },
            );
        }
        $lines = $counts->compute($found, $query->get());
        $lines = array_values(array_filter($lines, static fn (array $line): bool => match ($request->filter()) {
            'open' => $line['counted_qty'] === null,
            'verschillen' => $line['difference'] !== null && $line['difference'] !== 0,
            'hertellen' => $line['status'] === StockCountLine::RECOUNT || $line['recount_needed'],
            default => true,
        }));
        $offset = ($request->pageNumber() - 1) * $request->perPage();

        return new JsonResponse([
            'data' => array_map(CountData::line(...), array_slice($lines, $offset, $request->perPage())),
            'total' => count($lines),
            'page' => $request->pageNumber(),
            'per_page' => $request->perPage(),
        ]);
    }
}
