<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\WorkOrders\WorkOrderBook;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/workorders/{id}/restore: brings a deleted work order back (right `planning`).
 */
final class RestoreWorkOrderController
{
    public function __invoke(Request $request, string $workOrderId, WorkOrderBook $book, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restored = $book->restore($workOrderId, $user);
        $audit->record('werkorder_teruggezet', $user->id, ['werkorder' => $restored->number]);

        return new JsonResponse(WorkOrderJson::item($restored));
    }
}
