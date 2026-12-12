<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Settings\Modules;
use App\Domains\Settings\SettingsText;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderCosting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /api/workorders/{workOrder}/costing and /costing.xlsx: the nacalculatie of a work order (ADR 0084), rights
 * `werkorders` and `nacalculatie`. Purchase prices and the cost per hour are in it, so it is never cached and the
 * module Nacalculatie closes reading too (409 `module_off`).
 */
final class CostingController
{
    /**
     * The costing as JSON.
     */
    public function show(WorkOrder $workOrder, WorkOrderCosting $costing, Modules $modules): JsonResponse
    {
        if (! $modules->isOn('nacalculatie')) {
            return self::moduleOff();
        }

        $found = $costing->of($workOrder);

        return new JsonResponse([
            'work_order' => ['id' => $workOrder->id, 'number' => $workOrder->number, 'title' => $workOrder->title],
            'quote' => $found['quote'],
            ...$found['costing'],
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * The costing as .xlsx.
     */
    public function export(Request $request, WorkOrder $workOrder, WorkOrderCosting $costing, Modules $modules, AuditLog $audit): Response|JsonResponse
    {
        if (! $modules->isOn('nacalculatie')) {
            return self::moduleOff();
        }
        /** @var User $user */
        $user = $request->user();
        $audit->record('nacalculatie_export', $user->id, ['werkorder' => $workOrder->number]);

        return new Response($costing->workbook($workOrder), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="nacalculatie-'.$workOrder->number.'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** The answer while the module Nacalculatie is off. */
    private static function moduleOff(): JsonResponse
    {
        return new JsonResponse(['message' => SettingsText::get('module_off'), 'code' => 'module_off'], 409);
    }
}
