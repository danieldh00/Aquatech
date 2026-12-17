<?php

namespace App\Domains\Backups\Http;

use App\Domains\Backups\RestoreTest;
use App\Support\Spreadsheet\XlsxWriter;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * GET /api/admin/backups/restore-test/export: the last restore test as Excel: the outcome, the timed steps (blank to
 * live), every check and the history of earlier runs. 404 while the test never ran.
 */
final class ExportRestoreTestController
{
    private const array STATES = ['bezig' => 'Loopt', 'geslaagd' => 'Geslaagd', 'waarschuwing' => 'Waarschuwing', 'mislukt' => 'Mislukt', 'overgeslagen' => 'Overgeslagen'];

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
            ['Tijd tot live (blanco tot gezond, incl. database terugzetten)', self::duration($run['total_seconds'])],
            ['Aanleiding', $run['trigger'] === 'handmatig' ? 'Handmatig' : ($run['trigger'] === 'gepland' ? 'Gepland' : '')],
            ['Tabellen in de back-up', $run['tables']['backup']],
            ['Tabellen in productie', $run['tables']['production']],
            ['Migraties in de back-up', $run['migrations']['backup']],
            ['Migraties in productie', $run['migrations']['production']],
            ['Melding', $run['message']],
        ];
        $checks = array_map(static fn (array $check): array => [$check['name'], $check['ok'] ? 'ja' : 'nee'], $run['checks']);
        $steps = array_map(static fn (array $step): array => [$step['name'], $step['seconds'], self::duration($step['seconds']), $step['ok'] ? 'ja' : 'nee'], $run['steps']);
        $history = array_map(static fn (array $old): array => [
            self::moment($old['started_at']), self::STATES[$old['state']] ?? $old['state'], $old['backup_name'], $old['total_seconds'], self::duration($old['total_seconds']), $old['message'],
        ], $restoreTest->history());

        return new Response($writer->build([
            ['name' => 'Hersteltest', 'header' => ['Onderdeel', 'Waarde'], 'rows' => $summary],
            ['name' => 'Stappen', 'header' => ['Stap', 'Seconden', 'Duur', 'Geslaagd'], 'rows' => $steps],
            ['name' => 'Controles', 'header' => ['Controle', 'Geslaagd'], 'rows' => $checks],
            ['name' => 'Historie', 'header' => ['Gestart', 'Uitslag', 'Back-up', 'Seconden tot live', 'Tijd tot live', 'Melding'], 'rows' => $history],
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

    /** Seconds as minutes and seconds, e.g. "4 min 12 s"; empty for zero. */
    private static function duration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '';
        }

        return $seconds >= 60 ? intdiv($seconds, 60).' min '.($seconds % 60).' s' : $seconds.' s';
    }
}
