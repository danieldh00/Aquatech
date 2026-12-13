<?php

namespace App\Domains\Webshop\Report;

use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Response;

/**
 * GET /api/webshop/report.xlsx: the report as Excel: overview, per period, per article and per category. Amounts in euros.
 */
final class ExportReportController
{
    public function __invoke(ReportRequest $request, SalesReport $reports, XlsxWriter $writer): Response
    {
        $report = $reports->build($request->from(), $request->to(), $request->interval());
        $euro = static fn (int $cents): float => $cents / 100;
        $totals = $report['totals'];
        $row = static fn (array $bucket, array $first): array => [
            ...$first, $bucket['qty'], $bucket['revenue_cents'] / 100, $bucket['cost_cents'] / 100, $bucket['profit_cents'] / 100, $bucket['margin_pct'], $bucket['unknown_qty'],
        ];
        $header = ['Aantal', 'Omzet excl. btw', 'Inkoop (FIFO)', 'Brutowinst', 'Marge %', 'Inkoop onbekend (stuks)'];
        $sheets = [
            ['name' => 'Overzicht', 'header' => ['Onderdeel', 'Waarde'], 'rows' => [
                ['Periode', $report['from'].' t/m '.$report['to']],
                ['Bestellingen', $totals['orders']],
                ['Retourregels', $totals['return_lines']],
                ['Omzet excl. btw', $euro($totals['revenue_cents'])],
                ['Inkoopwaarde (FIFO)', $euro($totals['cost_cents'])],
                ['Brutowinst', $euro($totals['profit_cents'])],
                ['Marge %', $totals['margin_pct']],
                ['Omzet zonder bekende inkoop', $euro($totals['revenue_cents'] - $totals['known_revenue_cents'])],
                ['Voorraadwaarde nu (FIFO)', $euro($report['stock']['value_cents'])],
            ]],
            ['name' => 'Per periode', 'header' => ['Periode', ...$header], 'rows' => array_map(static fn (array $period): array => $row($period, [$period['start']]), $report['series'])],
            ['name' => 'Per artikel', 'header' => ['Artikelnummer', 'Omschrijving', 'Categorie', ...$header], 'rows' => array_map(static fn (array $item): array => $row($item, [$item['code'], $item['name'], $item['category']]), $report['items'])],
            ['name' => 'Per categorie', 'header' => ['Categorie', ...$header], 'rows' => array_map(static fn (array $category): array => $row($category, [$category['name']]), $report['categories'])],
        ];

        return new Response($writer->build($sheets), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="webshop-rapportage_'.$report['from'].'_'.$report['to'].'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
