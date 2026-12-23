<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\Appointments;
use App\Domains\WorkOrders\PlanSource;
use App\Domains\WorkOrders\WorkLog;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderCostingRecord;
use App\Domains\WorkOrders\WorkOrderInvoicer;
use App\Domains\WorkOrders\WorkOrderPhotos;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/workorders/{workOrder}: the whole work order with hours, material and (right `facturen`) its invoices.
 */
final class ShowWorkOrderController
{
    public function __invoke(Request $request, WorkOrder $workOrder, WorkLog $log, WorkOrderInvoicer $invoicer): JsonResponse
    {
        return new JsonResponse(self::payload($request, $workOrder, $log, $invoicer));
    }

    /**
     * The detail of a work order for the user of the request.
     *
     * @return array<string, mixed>
     */
    public static function payload(Request $request, WorkOrder $workOrder, WorkLog $log, WorkOrderInvoicer $invoicer): array
    {
        /** @var User $user */
        $user = $request->user();
        $share = app(Appointments::class)->shareOf($workOrder);
        if (! $user->hasRight('planning.bewerken')) {
            // The link is a bearer link to the customer's appointment page: only planners make, send and see it.
            $share['url'] = null;
        }
        $assignee = $workOrder->assignee_id === null ? null : (ListWorkOrdersController::names([$workOrder->assignee_id])[$workOrder->assignee_id] ?? null);

        return [...WorkOrderJson::detail(
            $workOrder,
            $log->forWorkOrder($workOrder->id),
            $user->hasRight('facturen.inzien') ? $invoicer->forWorkOrder($workOrder->id) : null,
            $assignee,
            $user->id,
            $user->hasRight('planning.bewerken'),
            $share,
            app(WorkOrderPhotos::class)->count($workOrder->id),
            WorkOrderCostingRecord::isFinal($workOrder->id),
        ), 'drawing' => $workOrder->plan_id === null ? null : app(PlanSource::class)->drawing($workOrder->plan_id)];
    }
}
