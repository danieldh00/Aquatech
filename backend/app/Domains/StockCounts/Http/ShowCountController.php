<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\StockCounts\StockCountLine;
use App\Domains\StockCounts\StockCounts;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/stock-counts/{count}: the count with live totals and the locations on its list.
 */
final class ShowCountController
{
    public function __invoke(string $count, StockCounts $counts): JsonResponse
    {
        $found = CountLookup::count($count);
        $lines = $counts->compute($found, $found->lines()->get());
        $locations = [];
        foreach ($lines as $line) {
            $locations[$line['location']] ??= ['location' => $line['location'], 'lines' => 0, 'open' => 0];
            $locations[$line['location']]['lines']++;
            if ($line['status'] !== StockCountLine::COUNTED) {
                $locations[$line['location']]['open']++;
            }
        }
        ksort($locations);

        return new JsonResponse([
            ...CountData::count($found),
            'totals' => $counts->totals($lines),
            'summary' => $found->summary,
            'location_list' => array_values($locations),
        ]);
    }
}
