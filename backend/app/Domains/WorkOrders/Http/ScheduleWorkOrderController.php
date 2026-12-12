<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderBook;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/workorders/{workOrder}/schedule: planning from the agenda (right `planning`).
 */
final class ScheduleWorkOrderController
{
    public function __invoke(ScheduleWorkOrderRequest $request, WorkOrder $workOrder, WorkOrderBook $book, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $saved = $book->schedule($workOrder, $request->scheduleInput(), $user);
        $audit->record('werkorder_ingepland', $user->id, ['werkorder' => $saved->number, 'datum' => $saved->planned_date?->toDateString()]);

        return new JsonResponse(WorkOrderJson::item($saved));
    }
}
