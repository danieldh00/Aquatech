<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\StockCounts\StockCountLine;
use App\Domains\StockCounts\StockCounts;
use App\Domains\Team\SensitiveData;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/stock-counts/{count}: the count with live totals, what "Tellen als 0" would write off and the locations on its list.
 */
final class ShowCountController
{
    public function __invoke(Request $request, string $count, StockCounts $counts): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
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
            'write_off' => CountData::writeOff($counts->writeOffAsZero($found, $lines, ! SensitiveData::hides(SensitiveData::PURCHASE, $user))),
            'summary' => $found->summary,
            'location_list' => array_values($locations),
        ]);
    }
}
