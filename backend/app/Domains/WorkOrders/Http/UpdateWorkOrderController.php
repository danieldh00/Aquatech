<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\WorkOrders\WorkLog;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderBook;
use App\Domains\WorkOrders\WorkOrderInvoicer;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/workorders/{workOrder}: saves the work order (steps ticked, material collected, report, status). With
 * `revision` a change by someone else in the meantime gives 409 `conflict`. Becoming Gereed makes a draft
 * invoice when the module Facturen is on and there is none yet (as in the old app).
 */
final class UpdateWorkOrderController
{
    public function __invoke(WorkOrderRequest $request, WorkOrder $workOrder, WorkOrderBook $book, WorkOrderInvoicer $invoicer, AuditLog $audit, WorkLog $log): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $before = $workOrder->status;
        $saved = $book->update($workOrder, $request->workOrderInput(), $user, $user->hasRight('planning.bewerken'), $user->hasRight(WorkOrderRequest::PRICES));
        $audit->record('werkorder_gewijzigd', $user->id, ['werkorder' => $saved->number, 'status' => $saved->status]);
        if ($before !== WorkOrder::DONE && $saved->status === WorkOrder::DONE) {
            $invoiceId = $invoicer->draftOnDone($saved, $user);
            if ($invoiceId !== null) {
                $audit->record('factuur_concept_uit_werkorder', $user->id, ['werkorder' => $saved->number, 'automatisch' => true]);
            }
        }

        return new JsonResponse(ShowWorkOrderController::payload($request, $saved, $log, $invoicer));
    }
}
