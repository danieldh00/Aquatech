<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\WorkOrders\WorkLog;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderInvoicer;
use App\Domains\WorkOrders\WorkOrderRefresh;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/workorders/{workOrder}/rezones and /rematerials: takes over the zones and nozzle settings from the plan, or
 * the planned material from the quote, again. The answer is the whole work order (new revision), `rezones` also
 * gives the points of attention of the plan.
 */
final class RefreshWorkOrderController
{
    public function zones(Request $request, WorkOrder $workOrder, WorkOrderRefresh $refresh, AuditLog $audit, WorkLog $log, WorkOrderInvoicer $invoicer): JsonResponse
    {
        $user = self::user($request);
        $result = $refresh->zonesFromPlan($workOrder);
        $audit->record('werkorder_zones_uit_plan', $user->id, ['werkorder' => $workOrder->number]);

        return new JsonResponse([...ShowWorkOrderController::payload($request, $result['workOrder'], $log, $invoicer), 'warnings' => $result['warnings']]);
    }

    public function materials(Request $request, WorkOrder $workOrder, WorkOrderRefresh $refresh, AuditLog $audit, WorkLog $log, WorkOrderInvoicer $invoicer): JsonResponse
    {
        $user = self::user($request);
        $saved = $refresh->materialsFromQuote($workOrder, $user);
        $audit->record('werkorder_materialen_uit_offerte', $user->id, ['werkorder' => $workOrder->number]);

        return new JsonResponse(ShowWorkOrderController::payload($request, $saved, $log, $invoicer));
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
