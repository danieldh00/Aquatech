<?php

namespace App\Domains\Webshop\Report;

use App\Domains\Team\SensitiveData;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Response;

/**
 * GET /api/webshop/report.xlsx: the report as Excel: overview, per period, per article and per category. Amounts in euros.
 *
 * @phpstan-import-type Figures from SalesReport
 */
final class ExportReportController
{
    private const array HEADER = ['Aantal', 'Omzet excl. btw', 'Inkoop (FIFO)', 'Brutowinst', 'Marge %', 'Inkoop onbekend (stuks)'];

    public function __invoke(ReportRequest $request, SalesReport $reports, XlsxWriter $writer): Response
    {
        $report = $reports->build($request->from(), $request->to(), $request->chartInterval());
        $totals = $report['totals'];

        $periodRows = [];
        foreach ($report['series'] as $period) {
            $periodRows[] = self::row($period, [$period['start']]);
        }
        $itemRows = [];
        foreach ($report['items'] as $item) {
            $itemRows[] = self::row($item, [$item['code'], $item['name'], $item['category']]);
        }
        $categoryRows = [];
        foreach ($report['categories'] as $category) {
            $categoryRows[] = self::row($category, [$category['name']]);
        }

        $sheets = [
            ['name' => 'Overzicht', 'header' => ['Onderdeel', 'Waarde'], 'rows' => [
                ['Periode', $report['from'].' t/m '.$report['to']],
                ['Bestellingen', $totals['orders']],
                ['Retourregels', $totals['return_lines']],
                ['Omzet excl. btw', $totals['revenue_cents'] / 100],
                ['Inkoopwaarde (FIFO)', $totals['cost_cents'] / 100],
                ['Brutowinst', $totals['profit_cents'] / 100],
                ['Marge %', $totals['margin_pct']],
                ['Omzet zonder bekende inkoop', ($totals['revenue_cents'] - $totals['known_revenue_cents']) / 100],
                ['Voorraadwaarde nu (FIFO)', $report['stock']['value_cents'] / 100],
            ]],
            ['name' => 'Per periode', 'header' => ['Periode', ...self::HEADER], 'rows' => $periodRows],
            ['name' => 'Per artikel', 'header' => ['Artikelnummer', 'Omschrijving', 'Categorie', ...self::HEADER], 'rows' => $itemRows],
            ['name' => 'Per categorie', 'header' => ['Categorie', ...self::HEADER], 'rows' => $categoryRows],
        ];

        return new Response($writer->build(SensitiveData::sheets($sheets, [
            SensitiveData::PURCHASE => ['Inkoop (FIFO)', 'Inkoopwaarde (FIFO)', 'Voorraadwaarde nu (FIFO)'],
            SensitiveData::MARGIN => ['Brutowinst', 'Marge %'],
        ], $request->user())), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="webshop-rapportage_'.$report['from'].'_'.$report['to'].'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * One row: the leading cells, then the figures of the bucket.
     *
     * @param  Figures  $bucket
     * @param  list<string>  $first
     * @return list<float|int|string|null>
     */
    private static function row(array $bucket, array $first): array
    {
        return [...$first, $bucket['qty'], $bucket['revenue_cents'] / 100, $bucket['cost_cents'] / 100, $bucket['profit_cents'] / 100, $bucket['margin_pct'], $bucket['unknown_qty']];
    }
}
