<?php

namespace App\Domains\Webshop\Http\Insights;

use App\Domains\Webshop\Insights\ShopFunnel;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /api/webshop/funnel.xlsx?days=: the funnel as Excel, a sheet with the steps and a sheet with the numbers per day.
 */
final class ExportFunnelController
{
    public function __invoke(Request $request, ShopFunnel $funnel, XlsxWriter $writer): Response
    {
        $request->validate(['days' => ['nullable', 'integer', 'min:1', 'max:'.ShopFunnel::MAX_RANGE_DAYS]]);
        $report = $funnel->report(($request->integer('days') ?: 30));

        $stepRows = [];
        foreach ([...$report['steps'], ...$report['extra']] as $step) {
            $stepRows[] = [$step['label'], $step['count'], $step['of_previous'] ?? ''];
        }
        $keys = [...array_keys(ShopFunnel::STEPS), ...array_keys(ShopFunnel::EXTRA)];
        $labels = [...array_values(ShopFunnel::STEPS), ...array_values(ShopFunnel::EXTRA)];
        $dayRows = [];
        foreach ($report['per_day'] as $dayCounts) {
            $cells = [$dayCounts['day']];
            foreach ($keys as $key) {
                $cells[] = $dayCounts[$key] ?? 0;
            }
            $dayRows[] = $cells;
        }

        return new Response($writer->build([
            ['name' => 'Funnel', 'header' => ['Stap', 'Aantal', 'Ten opzichte van de vorige stap (%)'], 'rows' => $stepRows],
            ['name' => 'Per dag', 'header' => ['Dag', ...$labels], 'rows' => $dayRows],
        ]), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="funnel_'.$report['from'].'_'.$report['to'].'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
