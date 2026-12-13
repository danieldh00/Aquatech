<?php

namespace App\Domains\Webshop\Http\Insights;

use App\Domains\Webshop\Insights\SearchMisses;
use App\Support\Spreadsheet\XlsxWriter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;

/**
 * GET /api/webshop/search-misses.xlsx: the search terms without a result as Excel.
 */
final class ExportSearchMissesController
{
    public function __invoke(SearchMisses $misses, XlsxWriter $writer): Response
    {
        $rows = array_map(static fn (array $item): array => [
            $item['term'], $item['hits'],
            CarbonImmutable::parse($item['first_at'])->timezone('Europe/Amsterdam')->format('d-m-Y'),
            CarbonImmutable::parse($item['last_at'])->timezone('Europe/Amsterdam')->format('d-m-Y'),
        ], $misses->list());

        return new Response($writer->build([['name' => 'Zoektermen', 'header' => ['Zoekterm', 'Keer gezocht', 'Eerste keer', 'Laatste keer'], 'rows' => $rows]]), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="zoektermen_'.now('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
