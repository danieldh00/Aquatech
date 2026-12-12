<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\StockCounts\StockCounts;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

/**
 * POST /api/stock-counts/{count}/lines/{line}/count: the manager records a counted quantity.
 */
final class RecordCountController
{
    public function __invoke(RecordCountRequest $request, string $count, string $line, StockCounts $counts): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = CountLookup::count($count);
        $saved = $counts->record($found, CountLookup::line($found, $line), $request->quantity(), $request->clientId(), $request->countedAt(), $actor);
        $computed = $counts->compute($found, new Collection([$saved]))[0];

        return new JsonResponse(CountData::line($computed));
    }
}
