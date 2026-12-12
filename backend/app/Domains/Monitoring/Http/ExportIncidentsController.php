<?php

namespace App\Domains\Monitoring\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Monitoring\MonitorIncident;
use App\Models\User;
use App\Support\Spreadsheet\XlsxWriter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** GET /api/admin/monitoring/incidents.xlsx: the history as Excel (at most 5000 rows, newest first). */
final class ExportIncidentsController
{
    private const int MAX_ROWS = 5000;

    public function __invoke(Request $request, XlsxWriter $writer, AuditLog $audit): Response
    {
        $moment = static fn (?CarbonImmutable $at): string => $at?->setTimezone('Europe/Amsterdam')->format('Y-m-d H:i') ?? '';
        $rows = [];
        foreach (MonitorIncident::query()->orderByDesc('last_at')->limit(self::MAX_ROWS)->get(MonitorIncident::COLUMNS) as $incident) {
            $rows[] = [
                $moment($incident->last_at), $incident->severity === 'fout' ? 'Fout' : 'Waarschuwing',
                $incident->state === MonitorIncident::OPEN ? 'Openstaand' : 'Opgelost', $incident->title, $incident->message,
                $moment($incident->first_at), $moment($incident->resolved_at), $incident->occurrences, $incident->check_key,
                $incident->notify_error,
            ];
        }
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('bewaking_export', $actor->id, ['regels' => count($rows)]);
        $content = $writer->build([[
            'name' => 'Bewaking',
            'header' => ['Laatst gezien', 'Ernst', 'Stand', 'Melding', 'Toelichting', 'Begonnen', 'Opgelost', 'Aantal', 'Controle', 'Meldingsfout'],
            'rows' => $rows,
        ]]);

        return new Response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="bewaking.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
