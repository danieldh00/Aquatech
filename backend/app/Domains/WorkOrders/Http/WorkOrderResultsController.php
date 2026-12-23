<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Dashboard\KpiValues;
use App\Domains\Quotes\Quote;
use App\Domains\Settings\Modules;
use App\Domains\Settings\SettingsText;
use App\Domains\WorkOrders\WorkOrderRefused;
use App\Domains\WorkOrders\WorkOrderResults;
use App\Models\User;
use Carbon\CarbonImmutable;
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
     * Who counts as the owner for "Marge per eigen uur" (Melding: TAK-0403); the screen loads the report again.
     *
     * @throws WorkOrderRefused
     */
    public function owner(ResultOwnerRequest $request, WorkOrderResults $results, Modules $modules, AuditLog $audit): JsonResponse
    {
        if (! $modules->isOn('nacalculatie')) {
            return self::moduleOff();
        }
        $results->setOwner($request->userId());
        /** @var User $user */
        $user = $request->user();
        $audit->record('resultaat_per_project_eigenaar', $user->id, ['owner' => $request->userId()]);

        return new JsonResponse(['owner' => $results->owner()]);
    }

    /**
     * The report as .xlsx.
     */
    public function export(WorkOrderResultsRequest $request, WorkOrderResults $results, Modules $modules, AuditLog $audit, KpiValues $values): Response|JsonResponse
    {
        if (! $modules->isOn('nacalculatie')) {
            return self::moduleOff();
        }
        /** @var User $user */
        $user = $request->user();
        $audit->record('resultaat_per_project_export', $user->id, []);

        return new Response($results->workbook($request->filters(), self::perKind($request, $values)), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="resultaat-per-project-'.now('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Revenue and margin per kind (Melding: TAK-0360) of what was invoiced or delivered in the period, this year without one:
     * the same figures as the tiles Brutowinst and Marge of the dashboard.
     *
     * @return list<list<string|float|null>>
     */
    private static function perKind(WorkOrderResultsRequest $request, KpiValues $values): array
    {
        $year = KpiValues::rangeOf('jaar', CarbonImmutable::now('Europe/Amsterdam'));
        $filters = $request->filters();
        $from = $filters['from'] ?? $year['from']->toDateString();
        $to = $filters['to'] ?? $year['to']->toDateString();
        $figures = $values->profitFigures($from, $to);
        $rows = [];
        foreach ($figures['kinds'] as $kind => $figure) {
            $rows[] = [
                Quote::KINDS[$kind], $figure['revenue'] / 100, ($figure['revenue'] - $figure['profit']) / 100, $figure['profit'] / 100,
                $figure['revenue'] > 0 ? round($figure['profit'] * 100 / $figure['revenue'], 2) : null, '',
            ];
        }
        $rows[] = ['Periode '.date('d-m-Y', (int) strtotime($from)).' t/m '.date('d-m-Y', (int) strtotime($to)), null, null, null, null, $figures['unknown'] === [] ? '' : 'Niet meegeteld: '.implode(', ', $figures['unknown'])];

        return $rows;
    }

    private static function moduleOff(): JsonResponse
    {
        return new JsonResponse(['message' => SettingsText::get('module_off'), 'code' => 'module_off'], 409);
    }
}
