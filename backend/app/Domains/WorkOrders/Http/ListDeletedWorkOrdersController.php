<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\WorkOrder;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/workorders-deleted: the deleted work orders (right `planning`), newest first, to restore one.
 */
final class ListDeletedWorkOrdersController
{
    public function __invoke(): JsonResponse
    {
        $rows = WorkOrder::query()->select(WorkOrder::COLUMNS)->whereNotNull('deleted_at')->whereRaw("coalesce(data->>'purged', '') <> 'true'")->orderByDesc('deleted_at')->limit(200)->get();

        return new JsonResponse(['data' => array_values(array_map(static fn (WorkOrder $workOrder): array => WorkOrderJson::item($workOrder), $rows->all()))]);
    }
}
