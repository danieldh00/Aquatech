<?php

namespace App\Domains\Logboek\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Logboek\AppLogEntry;
use App\Models\User;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Response;

/** GET /api/admin/logs.xlsx: the filtered Logboek as Excel (at most 5000 lines, newest first). */
final class ExportLogController
{
    private const int MAX_ROWS = 5000;

    private const array LEVEL_LABELS = ['info' => 'Info', 'warn' => 'Waarschuwing', 'error' => 'Fout'];

    public function __invoke(LogFilterRequest $request, XlsxWriter $writer, AuditLog $audit): Response
    {
        $rows = [];
        foreach ($request->logQuery()->limit(self::MAX_ROWS)->get(['logged_at', 'level', 'source', 'message', 'error_id', 'request_id', 'duration_ms']) as $line) {
            /** @var AppLogEntry $line */
            $rows[] = [
                $line->logged_at->setTimezone('Europe/Amsterdam')->format('Y-m-d H:i:s'), self::LEVEL_LABELS[$line->level] ?? $line->level,
                $line->source, $line->message, $line->error_id ?? '', $line->request_id ?? '', $line->duration_ms ?? '',
            ];
        }
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('logboek_export', $actor->id, ['regels' => count($rows)]);
        $content = $writer->build([[
            'name' => 'Logboek',
            'header' => ['Tijdstip', 'Niveau', 'Bron', 'Melding', 'Foutcode', 'Verzoek-id', 'Duur (ms)'],
            'rows' => $rows,
        ]]);

        return new Response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="logboek.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
