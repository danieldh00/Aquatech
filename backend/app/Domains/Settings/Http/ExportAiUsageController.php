<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\AiModels;
use App\Domains\Settings\AiUsage;
use App\Models\User;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Response;

/** GET /api/admin/ai-usage/export: the requests of the period as Excel (at most 5000 rows, newest first). */
final class ExportAiUsageController
{
    private const int MAX_ROWS = 5000;

    public function __invoke(AiUsageRequest $request, XlsxWriter $writer): Response
    {
        $usages = AiUsage::query()->whereBetween('created_at', [$request->start(), $request->end()])->orderByDesc('created_at')->limit(self::MAX_ROWS)->get();
        $ids = $usages->pluck('user_id')->filter()->unique()->values()->all();
        /** @var array<string, string> $names */
        $names = $ids === [] ? [] : User::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
        $rows = [];
        foreach ($usages as $usage) {
            $rows[] = [
                $usage->created_at->setTimezone('Europe/Amsterdam')->format('Y-m-d H:i'),
                $usage->user_id === null ? '' : ($names[$usage->user_id] ?? ''),
                AiUsage::FEATURES[$usage->feature] ?? $usage->feature,
                AiModels::SELECTABLE[$usage->model] ?? $usage->model,
                $usage->input_tokens,
                $usage->output_tokens,
                round($usage->cost_usd_micro / 1_000_000, 4),
                round($usage->cost_eur_micro / 1_000_000, 4),
            ];
        }
        $content = $writer->build([[
            'name' => 'AI-kosten',
            'header' => ['Moment', 'Gebruiker', 'Functie', 'Model', 'Invoertokens', 'Uitvoertokens', 'Kosten (USD)', 'Kosten (EUR)'],
            'rows' => $rows,
        ]]);

        return new Response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="ai-kosten.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
