<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\StockCounts\StockCounts;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/stock-counts/{count}/recount: mark counted lines for recounting. Answers how many were marked.
 */
final class RecountController
{
    public function __invoke(RecountRequest $request, string $count, StockCounts $counts, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = CountLookup::count($count);
        $marked = $counts->recount($found, $request->lineIds(), $request->overThreshold());
        $audit->record('stock_count.recount', $actor->id, ['count' => $found->number, 'lines' => $marked]);

        return new JsonResponse(['marked' => $marked]);
    }
}
