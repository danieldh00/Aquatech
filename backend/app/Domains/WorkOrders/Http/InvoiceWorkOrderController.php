<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderInvoicer;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/workorders/{workOrder}/invoice: makes the draft invoice of the work order (rights `werkorders` and
 * `facturen`, module Facturen). Answers with the invoice id and warnings (a missing price or hourly rate).
 */
final class InvoiceWorkOrderController
{
    public function __invoke(Request $request, WorkOrder $workOrder, WorkOrderInvoicer $invoicer, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $invoicer->invoice($workOrder, $user);
        $audit->record('factuur_concept_uit_werkorder', $user->id, ['werkorder' => $workOrder->number]);

        return new JsonResponse($result, 201);
    }
}
