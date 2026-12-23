<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Quotes\DocumentKind;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderData;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Response;

/**
 * GET /api/workorders.xlsx: the work orders of the list (same filters, no paging, at most 5000) as Excel.
 */
final class ExportWorkOrdersController
{
    private const int LIMIT = 5000;

    public function __invoke(ListWorkOrdersRequest $request, XlsxWriter $writer): Response
    {
        $rows = DocumentKind::select(ListWorkOrdersController::filtered($request, WorkOrder::query()->select(WorkOrder::LIST_COLUMNS)), 'work_orders')
            ->orderByRaw('planned_date is null')->orderBy('planned_date')->orderBy('start_time')->orderByDesc('number')->limit(self::LIMIT)->get();
        $names = ListWorkOrdersController::names(array_values(array_filter($rows->map(static fn (WorkOrder $workOrder): ?string => $workOrder->assignee_id)->all())));
        $lines = [];
        foreach ($rows as $workOrder) {
            $progress = WorkOrderData::progress(WorkOrderData::clean($workOrder->data));
            $lines[] = [
                $workOrder->number, $workOrder->quote_number ?? $workOrder->web_order_number ?? '', $workOrder->title, $workOrder->customer_name, $workOrder->address,
                $workOrder->planned_date?->format('d-m-Y') ?? '', $workOrder->start_time ?? '',
                $workOrder->assignee_id === null ? '' : ($names[$workOrder->assignee_id] ?? ''),
                WorkOrder::STATUSES[$workOrder->status] ?? $workOrder->status,
                $progress['done'], $progress['steps'], $progress['hours'], $progress['actual_hours'],
                $workOrder->updated_at?->timezone('Europe/Amsterdam')->format('d-m-Y H:i') ?? '', DocumentKind::of($workOrder)['sales_kind_label'],
            ];
        }
        $sheet = ['name' => 'Werkorders', 'header' => [
            'Nummer', 'Offerte of order', 'Omschrijving', 'Klant', 'Adres', 'Datum', 'Starttijd', 'Uitvoerder', 'Status', 'Stappen klaar', 'Stappen', 'Uren gepland', 'Uren werkelijk', 'Laatst gewijzigd', 'Soort',
        ], 'rows' => $lines];

        return new Response($writer->build([$sheet]), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="werkorders-'.now('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
