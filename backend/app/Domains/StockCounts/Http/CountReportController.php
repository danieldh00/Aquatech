<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\StockCounts\CountReport;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/stock-counts/{count}/report: the count report as JSON: the count with totals, all lines with difference
 * and value, and the log of every input of the counters. The Excel file is `report.xlsx`.
 */
final class CountReportController
{
    public function __invoke(Request $request, string $count, CountReport $report, AuditLog $audit): JsonResponse
    {
        $found = CountLookup::count($count);
        $data = $report->build($found);
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('stock_count.report', $actor->id, ['count' => $found->number]);

        return new JsonResponse([
            ...CountData::count($found),
            'totals' => $data['totals'],
            'lines' => array_map(CountData::line(...), $data['lines']),
            'entries' => $data['entries'],
        ]);
    }
}
