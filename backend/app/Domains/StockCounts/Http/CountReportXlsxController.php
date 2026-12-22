<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\StockCounts\CountReport;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /api/stock-counts/{count}/report.xlsx: the count report as an Excel file (contains prices).
 */
final class CountReportXlsxController
{
    public function __invoke(Request $request, string $count, CountReport $report, AuditLog $audit): Response
    {
        $found = CountLookup::count($count);
        $file = $report->workbook($found, $request->user());
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('stock_count.report_xlsx', $actor->id, ['count' => $found->number]);

        return new Response($file, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="Telrapport '.preg_replace('/[^\w.()-]/', '', $found->number).'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
