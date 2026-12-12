<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\StockCounts\StockCounts;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/stock-counts/{count}/cancel: stop a running count without booking anything.
 */
final class CancelCountController
{
    public function __invoke(Request $request, string $count, StockCounts $counts, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $cancelled = $counts->cancel(CountLookup::count($count));
        $audit->record('stock_count.cancelled', $actor->id, ['count' => $cancelled->number]);

        return new JsonResponse(CountData::count($cancelled));
    }
}
