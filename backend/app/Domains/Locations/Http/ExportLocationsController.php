<?php

namespace App\Domains\Locations\Http;

use App\Domains\Locations\Locations;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Response;

/**
 * The overview of all dossiers (one line per address) as one Excel sheet, like the old "Excel" of Klantdossiers.
 */
final class ExportLocationsController
{
    public function __invoke(Locations $locations, XlsxWriter $writer): Response
    {
        $rows = [];
        foreach ($locations->list() as $location) {
            $rows[] = [
                str_replace("\n", ', ', $location['address']), implode(', ', $location['customers']),
                $location['installations'], $location['completed'], $location['photos'], $location['requests'], $location['open_requests'],
                $location['last_completed_on'],
            ];
        }
        $bytes = $writer->build([[
            'name' => 'Klantdossiers',
            'header' => ['Adres', 'Klant', 'Installaties', 'Opgeleverd', "Foto's", 'Meldingen', 'Open meldingen', 'Laatst opgeleverd'],
            'rows' => $rows,
        ]]);

        return new Response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="klantdossiers.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
