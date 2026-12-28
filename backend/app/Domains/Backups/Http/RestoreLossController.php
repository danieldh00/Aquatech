<?php

namespace App\Domains\Backups\Http;

use App\Domains\Backups\RestoreLoss;
use App\Support\Spreadsheet\XlsxWriter;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** What exists only in the data from before the last full restore: on the screen and as Excel (Melding: TAK-0539). */
final class RestoreLossController
{
    /** Lines per kind on the screen; the Excel file has them all. */
    private const int SCREEN_ROWS = 10;

    public function show(RestoreLoss $loss): JsonResponse
    {
        return new JsonResponse(['report' => $loss->report(self::SCREEN_ROWS)]);
    }

    public function export(RestoreLoss $loss, XlsxWriter $writer): Response|JsonResponse
    {
        $report = $loss->report();
        if ($report === null) {
            return new JsonResponse(['message' => 'Er is geen teruggezette back-up om mee te vergelijken.'], 404);
        }
        $sheets = [['name' => 'Overzicht', 'header' => ['Soort', 'Aantal', 'Wat te doen'], 'rows' => array_map(static fn (array $kind): array => [$kind['title'], $kind['count'], $kind['advice']], $report['kinds'])]];
        foreach ($report['kinds'] as $kind) {
            $sheets[] = [
                'name' => $kind['title'],
                'header' => ['Nummer of naam', 'Omschrijving', 'Bedrag', 'Moment'],
                'rows' => array_map(static fn (array $row): array => [
                    $row['label'], $row['detail'], $row['amount_cents'] === null ? null : $row['amount_cents'] / 100,
                    $row['at'] === '' ? '' : CarbonImmutable::parse($row['at'])->timezone('Europe/Amsterdam')->format('Y-m-d H:i'),
                ], $kind['rows']),
            ];
        }

        return new Response($writer->build($sheets), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="verloren-na-terugzetten-'.now()->timezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
