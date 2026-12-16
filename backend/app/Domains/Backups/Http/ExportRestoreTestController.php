<?php

namespace App\Domains\Backups\Http;

use App\Domains\Backups\RestoreTest;
use App\Support\Spreadsheet\XlsxWriter;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * GET /api/admin/backups/restore-test/export: the last restore test as Excel, a sheet with the outcome and a sheet with
 * every check. 404 while the test never ran.
 */
final class ExportRestoreTestController
{
    private const array STATES = ['bezig' => 'Loopt', 'geslaagd' => 'Geslaagd', 'waarschuwing' => 'Waarschuwing', 'mislukt' => 'Mislukt'];

    public function __invoke(RestoreTest $restoreTest, XlsxWriter $writer): Response|JsonResponse
    {
        $run = $restoreTest->last();
        if ($run === null) {
            return new JsonResponse(['message' => 'De hersteltest is nog niet gedraaid.'], 404);
        }
        $summary = [
            ['Uitslag', self::STATES[$run['state']] ?? $run['state']],
            ['Gestart', self::moment($run['started_at'])],
            ['Klaar', self::moment($run['finished_at'])],
            ['Back-up', $run['backup_name']],
            ['Back-up gemaakt', self::moment($run['backup_at'])],
            ['Tabellen in de back-up', $run['tables']['backup']],
            ['Tabellen in productie', $run['tables']['production']],
            ['Migraties in de back-up', $run['migrations']['backup']],
            ['Migraties in productie', $run['migrations']['production']],
            ['Melding', $run['message']],
        ];
        $checks = array_map(static fn (array $check): array => [$check['name'], $check['ok'] ? 'ja' : 'nee'], $run['checks']);

        return new Response($writer->build([
            ['name' => 'Hersteltest', 'header' => ['Onderdeel', 'Waarde'], 'rows' => $summary],
            ['name' => 'Controles', 'header' => ['Controle', 'Geslaagd'], 'rows' => $checks],
        ]), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="hersteltest-'.now()->timezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** An ISO timestamp from the run as Amsterdam time, or null when the script wrote none. */
    private static function moment(string $stamp): ?string
    {
        return $stamp === '' ? null : CarbonImmutable::parse($stamp)->timezone('Europe/Amsterdam')->format('Y-m-d H:i');
    }
}
