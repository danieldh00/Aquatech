<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\StockCounts\StockCounts;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

/**
 * POST /api/stock-counts/{count}/blind-lines/{line}/count: a counter records a counted quantity. The answer never
 * holds an expected quantity, a difference or a price.
 */
final class BlindRecordCountController
{
    public function __invoke(RecordCountRequest $request, string $count, string $line, StockCounts $counts): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = CountLookup::count($count);
        $saved = $counts->record($found, CountLookup::line($found, $line), $request->quantity(), $request->clientId(), $request->countedAt(), $actor);
        $computed = $counts->compute($found, new Collection([$saved]))[0];

        return new JsonResponse(CountData::blindLine($computed));
    }
}
