<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Settings\Modules;
use App\Domains\Settings\SettingsText;
use App\Domains\WorkOrders\WorkOrderResults;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * GET /api/workorders-results and .xlsx: "Resultaat per project" (Melding: TAK-0357), only with `gegevens.nacalculatie`
 * (Beheerder) and the module Nacalculatie on (409 `module_off`). Never cached.
 */
final class WorkOrderResultsController
{
    /**
     * The report as JSON.
     */
    public function index(WorkOrderResultsRequest $request, WorkOrderResults $results, Modules $modules): JsonResponse
    {
        return $modules->isOn('nacalculatie') ? new JsonResponse($results->report($request->filters()), 200, ['Cache-Control' => 'no-store']) : self::moduleOff();
    }

    /**
     * The report as .xlsx.
     */
    public function export(WorkOrderResultsRequest $request, WorkOrderResults $results, Modules $modules, AuditLog $audit): Response|JsonResponse
    {
        if (! $modules->isOn('nacalculatie')) {
            return self::moduleOff();
        }
        /** @var User $user */
        $user = $request->user();
        $audit->record('resultaat_per_project_export', $user->id, []);

        return new Response($results->workbook($request->filters()), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="resultaat-per-project-'.now('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }

    private static function moduleOff(): JsonResponse
    {
        return new JsonResponse(['message' => SettingsText::get('module_off'), 'code' => 'module_off'], 409);
    }
}
