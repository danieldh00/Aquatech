<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\StockCounts\StockCounts;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/stock-counts: freeze a new count. 409 when another count runs, the year is done or nothing is to count.
 */
final class StartCountController
{
    public function __invoke(StartCountRequest $request, StockCounts $counts, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $count = $counts->start($request->kind(), $request->referenceDate(), $request->locations(), $request->thresholdCents(), $request->thresholdPct(), $request->note(), $actor, $request->categoryIds(), $request->supplierId());
        $audit->record('stock_count.started', $actor->id, ['count' => $count->number, 'kind' => $count->kind]);

        return new JsonResponse(CountData::count($count), 201);
    }
}
