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
 * The nacalculatie of a work order (ADR 0170), rights `werkorders` and `gegevens.nacalculatie` (Beheerder). Purchase
 * prices and the cost per hour are in it, so it is never cached and the module Nacalculatie closes reading too (409 `module_off`).
 *
 * @phpstan-import-type Costing from WorkOrderCosting
 */
final class CostingController
{
    /**
     * GET /api/workorders/{workOrder}/costing.
     */
    public function show(WorkOrder $workOrder, WorkOrderCosting $costing, Modules $modules): JsonResponse
    {
        return $modules->isOn('nacalculatie') ? self::answer($workOrder, $costing, $costing->of($workOrder)) : self::moduleOff();
    }

    /**
     * POST /api/workorders/{workOrder}/costing/preview: the figures with the lines as typed, nothing is saved.
     */
    public function preview(CostingRequest $request, WorkOrder $workOrder, WorkOrderCosting $costing, Modules $modules): JsonResponse
    {
        return $modules->isOn('nacalculatie') ? self::answer($workOrder, $costing, $costing->preview($workOrder, $request->lines() ?? [], $request->basis())) : self::moduleOff();
    }

    /**
     * PUT /api/workorders/{workOrder}/costing: saves the lines as a concept.
     */
    public function update(CostingRequest $request, WorkOrder $workOrder, WorkOrderCosting $costing, Modules $modules, AuditLog $audit): JsonResponse
    {
        return $this->save($request, $workOrder, $costing, $modules, $audit, false);
    }

    /**
     * POST /api/workorders/{workOrder}/costing/finalize: makes it final and books the material off stock. Without `lines`
     * everything is taken over as it stands. Again after a correction: only the difference is booked.
     */
    public function finalize(CostingRequest $request, WorkOrder $workOrder, WorkOrderCosting $costing, Modules $modules, AuditLog $audit): JsonResponse
    {
        return $this->save($request, $workOrder, $costing, $modules, $audit, true);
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

    private function save(CostingRequest $request, WorkOrder $workOrder, WorkOrderCosting $costing, Modules $modules, AuditLog $audit, bool $final): JsonResponse
    {
        if (! $modules->isOn('nacalculatie')) {
            return self::moduleOff();
        }
        /** @var User $user */
        $user = $request->user();
        $costing->save($workOrder, $request->lines(), $request->integer('revision'), $final, $user, $request->basis(), $request->returns());
        $audit->record($final ? 'nacalculatie_definitief' : 'nacalculatie_opgeslagen', $user->id, ['werkorder' => $workOrder->number]);

        return self::answer($workOrder, $costing, $costing->of($workOrder));
    }

    /**
     * @param  Costing  $figures
     */
    private static function answer(WorkOrder $workOrder, WorkOrderCosting $costing, array $figures): JsonResponse
    {
        return new JsonResponse(['work_order' => ['id' => $workOrder->id, 'number' => $workOrder->number, 'title' => $workOrder->title], ...$figures, 'returns' => $costing->returns($workOrder, $figures)], 200, ['Cache-Control' => 'no-store']);
    }

    /** The answer while the module Nacalculatie is off. */
    private static function moduleOff(): JsonResponse
    {
        return new JsonResponse(['message' => SettingsText::get('module_off'), 'code' => 'module_off'], 409);
    }
}
