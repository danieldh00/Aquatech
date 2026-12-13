<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\Appointments;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderData;
use App\Support\Spreadsheet\XlsxWriter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;

/**
 * GET /api/planning.xlsx?from&to (right `planning`): the planning of a period as Excel, one line per work day of a
 * work order (cancelled ones left out), optionally for one installer (`assignee_id`, or `none` for unassigned).
 */
final class ExportPlanningController
{
    private const array APPOINTMENT = [
        'geen' => '', 'niet_gedeeld' => 'Niet naar de klant', 'wacht' => 'Wacht op klant', 'bevestigd' => 'Bevestigd door klant', 'ander_moment' => 'Klant vraagt ander moment',
    ];

    public function __invoke(ListWorkOrdersRequest $request, XlsxWriter $writer): Response
    {
        $from = $request->string('from')->toString();
        $to = $request->string('to')->toString();
        $query = ListWorkOrdersController::filtered($request, WorkOrder::query()->select(WorkOrder::LIST_COLUMNS))->where('status', '!=', WorkOrder::CANCELLED);
        if ($request->filled('assignee_id')) {
            $assignee = $request->string('assignee_id')->toString();
            $assignee === 'none' ? $query->whereNull('assignee_id') : $query->where('assignee_id', $assignee);
        }
        $rows = $query->orderBy('planned_date')->orderBy('start_time')->orderBy('number')->limit(2000)->get();
        $names = ListWorkOrdersController::names(array_values(array_filter($rows->map(static fn (WorkOrder $workOrder): ?string => $workOrder->assignee_id)->all())));
        $lines = [];
        foreach ($rows as $workOrder) {
            if ($workOrder->planned_date === null) {
                continue;
            }
            $days = WorkOrderData::workDays($workOrder->planned_date->toDateString(), $workOrder->days);
            foreach ($days as $index => $day) {
                if ($day < $from || $day > $to) {
                    continue;
                }
                $lines[] = [
                    CarbonImmutable::parse($day)->format('d-m-Y'), $workOrder->start_time ?? '', $workOrder->end_time ?? '',
                    $workOrder->assignee_id === null ? '' : ($names[$workOrder->assignee_id] ?? ''), $workOrder->number,
                    count($days) > 1 ? ($index + 1).'/'.count($days) : '', $workOrder->customer_name, $workOrder->address, $workOrder->title,
                    WorkOrder::STATUSES[$workOrder->status] ?? $workOrder->status, self::APPOINTMENT[Appointments::stateOf($workOrder)['state']] ?? '',
                ];
            }
        }
        usort($lines, static fn (array $left, array $right): int => [substr($left[0], 6), substr($left[0], 3, 2), substr($left[0], 0, 2), $left[1]] <=> [substr($right[0], 6), substr($right[0], 3, 2), substr($right[0], 0, 2), $right[1]]);
        $sheet = ['name' => 'Planning', 'header' => ['Datum', 'Van', 'Tot', 'Uitvoerder', 'Werkorder', 'Dag', 'Klant', 'Adres', 'Omschrijving', 'Status', 'Afspraak'], 'rows' => $lines];

        return new Response($writer->build([$sheet]), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="planning-'.$from.'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
