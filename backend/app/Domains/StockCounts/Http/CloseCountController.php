<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\StockCounts\StockCounts;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/stock-counts/{count}/close: book the differences and lock the count. All or nothing; 409 with a code when
 * lines are open, still to recount or the count changed meanwhile.
 */
final class CloseCountController
{
    public function __invoke(CloseCountRequest $request, string $count, StockCounts $counts, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $closed = $counts->close(CountLookup::count($count), $request->open(), $request->acceptRecounts(), $actor);
        $totals = $closed->summary['totals'] ?? [];
        $audit->record('stock_count.closed', $actor->id, ['count' => $closed->number, 'booked' => is_array($totals) && is_int($totals['booked'] ?? null) ? $totals['booked'] : 0]);

        return new JsonResponse([...CountData::count($closed), 'summary' => $closed->summary]);
    }
}
