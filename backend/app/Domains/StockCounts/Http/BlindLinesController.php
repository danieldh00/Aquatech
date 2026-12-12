<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\StockCounts\CountConflict;
use App\Domains\StockCounts\CountText;
use App\Domains\StockCounts\StockCount;
use App\Domains\StockCounts\StockCounts;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/stock-counts/{count}/blind-lines?location=: the lines of one location to count blind. Only for a running
 * count; never an expected quantity or a price.
 */
final class BlindLinesController
{
    public function __invoke(BlindLinesRequest $request, string $count, StockCounts $counts): JsonResponse
    {
        $found = CountLookup::count($count);
        if ($found->status !== StockCount::COUNTING) {
            throw new CountConflict(CountText::get('not_running'), 'closed');
        }
        $rows = $found->lines()->where('location', $request->location())->orderBy('code')->get();

        return new JsonResponse(['data' => array_map(CountData::blindLine(...), $counts->compute($found, $rows))]);
    }
}
