<?php

namespace App\Domains\Planner\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Planner\PlanHistory;
use App\Domains\Planner\PlanView;
use App\Models\User;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Response;

/** GET /api/admin/plan-requests.xlsx: the filtered timeline of all plans as Excel (at most 5000 lines, newest first). */
final class ExportPlanRequestsController
{
    private const int MAX_ROWS = 5000;

    private const array ACTION_LABELS = [
        'aangemaakt' => 'Aangemaakt',
        'bijgewerkt' => 'Bijgewerkt',
        'verwijderd' => 'Verwijderd',
        'ter_controle' => 'Ter controle',
        'goedgekeurd' => 'Goedgekeurd',
        'heropend' => 'Goedkeuring ingetrokken',
        'ingediend' => 'Ingediend zonder account',
    ];

    public function __invoke(PlanRequestFilterRequest $request, XlsxWriter $writer, AuditLog $audit): Response
    {
        /** @var list<PlanHistory> $entries */
        $entries = $request->requestQuery()->limit(self::MAX_ROWS)->get()->all();
        $names = PlanView::names(array_values(array_unique(array_filter(array_map(static fn (PlanHistory $entry): ?string => $entry->user_id, $entries)))));
        /** @var list<list<scalar|null>> $rows */
        $rows = [];
        foreach ($entries as $entry) {
            $summary = $entry->summary;
            $rows[] = [
                $entry->created_at?->setTimezone('Europe/Amsterdam')->format('Y-m-d H:i') ?? '',
                $entry->updated_at?->setTimezone('Europe/Amsterdam')->format('Y-m-d H:i') ?? '',
                self::ACTION_LABELS[$entry->action] ?? $entry->action,
                $entry->user_id === null ? '' : ($names[$entry->user_id] ?? 'Verwijderde gebruiker'),
                $entry->title,
                self::text($entry, 'customer_name'),
                self::text($entry, 'address'),
                $entry->getAttribute('plan_row_id') === null || $entry->getAttribute('plan_deleted_at') !== null ? 'ja' : 'nee',
                self::number($summary, 'areas'), self::number($summary, 'totalM2'), self::number($summary, 'sprinklers'), self::number($summary, 'zones'),
            ];
        }
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('aanvragen_export', $actor->id, ['regels' => count($rows)]);
        $content = $writer->build([[
            'name' => 'Aanvragen',
            'header' => ['Eerste keer', 'Laatst bijgewerkt', 'Actie', 'Gebruiker', 'Plan', 'Klant', 'Adres', 'Plan verwijderd', 'Vlakken', 'm²', 'Sproeiers', 'Zones'],
            'rows' => $rows,
        ]]);

        return new Response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="aanvragen.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * A number from the plan summary, or an empty cell when it is absent.
     *
     * @param  array<string, mixed>  $summary
     */
    private static function number(array $summary, string $key): int|float|string
    {
        $value = $summary[$key] ?? null;

        return is_int($value) || is_float($value) ? $value : '';
    }

    private static function text(PlanHistory $entry, string $column): string
    {
        $value = $entry->getAttribute($column);

        return is_string($value) ? $value : '';
    }
}
