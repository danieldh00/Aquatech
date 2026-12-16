<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderStock;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/workorders/{workOrder}/stock: per planned article what the plan asks for, what is booked off, what this
 * work order reserves and what the warehouse has.
 */
final class StockPanelController
{
    public function __invoke(WorkOrder $workOrder, WorkOrderStock $stock): JsonResponse
    {
        return new JsonResponse(['data' => $stock->panel($workOrder), ...$stock->unreserved($workOrder)]);
    }
}
