<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\PriceOverview;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Response;

/**
 * GET /api/articles/price-overview/export: the same overview as Excel (euros as numbers, margins in percent).
 */
final class ExportPriceOverviewController
{
    private const array HEADER = ['Code', 'Omschrijving', 'Eenheid', 'Inkoopprijs', 'Factor', 'Bron', 'Verkoopprijs excl. btw', 'Nieuwe verkoopprijs', 'Marge %', 'Nieuwe marge %', 'Opmerking'];

    public function __invoke(PriceOverview $overview, XlsxWriter $writer): Response
    {
        $rows = [];
        foreach ($overview->rows() as $row) {
            $rows[] = [
                $row['code'], $row['name'], $row['unit'], self::euros($row['cost_price_cents']), $row['factor'], $row['source'],
                self::euros($row['sale_price_cents']), self::euros($row['new_price_cents']), $row['margin_pct'], $row['new_margin_pct'], $row['problem'],
            ];
        }

        return new Response($writer->build([['name' => 'Prijsfactor', 'header' => self::HEADER, 'rows' => $rows]]), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="prijsfactor-'.now()->timezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }

    private static function euros(?int $cents): ?float
    {
        return $cents === null ? null : $cents / 100;
    }
}
