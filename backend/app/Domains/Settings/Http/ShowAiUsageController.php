<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\AiModels;
use App\Domains\Settings\AiUsage;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/admin/ai-usage: the AI costs of the period in total and per function, model and user, plus a page of the
 * separate requests (newest first). Costs are the ones logged with each request.
 */
final class ShowAiUsageController
{
    public function __invoke(AiUsageRequest $request, Settings $settings): JsonResponse
    {
        $start = $request->start();
        $end = $request->end();
        $perPage = $request->integer('per_page', 25);
        $period = static fn () => AiUsage::query()->whereBetween('created_at', [$start, $end]);
        $sums = 'COUNT(*) AS requests, COALESCE(SUM(input_tokens), 0) AS input_tokens, COALESCE(SUM(output_tokens), 0) AS output_tokens, COALESCE(SUM(cost_usd_micro), 0) AS cost_usd_micro, COALESCE(SUM(cost_eur_micro), 0) AS cost_eur_micro';
        $group = static function (string $column) use ($period, $sums): array {
            $expression = match ($column) {
                'user_id' => 'user_id AS grp',
                'feature' => 'feature AS grp',
                default => 'model AS grp',
            };
            $rows = [];
            foreach ($period()->toBase()->selectRaw($expression)->selectRaw($sums)->groupBy($column)->orderByDesc('cost_eur_micro')->get() as $row) {
                $rows[] = [
                    'key' => is_string($row->grp) ? $row->grp : '',
                    'requests' => self::int($row->requests),
                    'input_tokens' => self::int($row->input_tokens),
                    'output_tokens' => self::int($row->output_tokens),
                    'cost_eur' => self::int($row->cost_eur_micro) / 1_000_000,
                    'cost_usd' => self::int($row->cost_usd_micro) / 1_000_000,
                ];
            }

            return $rows;
        };

        $total = $period()->toBase()->selectRaw($sums)->first();
        $page = $period()->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);
        $userIds = $page->getCollection()->pluck('user_id')->filter()->unique()->values()->all();
        /** @var array<string, string> $names */
        $names = $userIds === [] ? [] : User::query()->whereIn('id', $userIds)->pluck('name', 'id')->all();

        $byUser = $group('user_id');
        $allUserIds = array_values(array_filter(array_column($byUser, 'key'), static fn (string $id): bool => $id !== ''));
        /** @var array<string, string> $allNames */
        $allNames = $allUserIds === [] ? [] : User::query()->whereIn('id', $allUserIds)->pluck('name', 'id')->all();

        return new JsonResponse([
            'from' => $start->setTimezone('Europe/Amsterdam')->format('Y-m-d'),
            'to' => $end->setTimezone('Europe/Amsterdam')->format('Y-m-d'),
            'eur_cents_per_usd' => $settings->int('aiEurCentsPerUsd'),
            'model' => $settings->string('aiModel'),
            'total' => [
                'requests' => self::int($total->requests ?? 0),
                'input_tokens' => self::int($total->input_tokens ?? 0),
                'output_tokens' => self::int($total->output_tokens ?? 0),
                'cost_eur' => self::int($total->cost_eur_micro ?? 0) / 1_000_000,
                'cost_usd' => self::int($total->cost_usd_micro ?? 0) / 1_000_000,
            ],
            'by_feature' => array_map(static fn (array $row): array => [...$row, 'label' => AiUsage::FEATURES[$row['key']] ?? $row['key']], $group('feature')),
            'by_model' => array_map(static fn (array $row): array => [...$row, 'label' => AiModels::SELECTABLE[$row['key']] ?? $row['key']], $group('model')),
            'by_user' => array_map(static fn (array $row): array => [...$row, 'label' => $allNames[$row['key']] ?? 'Onbekend'], $byUser),
            'requests' => [
                'data' => $page->getCollection()->map(static fn (AiUsage $usage): array => [
                    'id' => $usage->id,
                    'at' => $usage->created_at->toIso8601String(),
                    'user' => $usage->user_id === null ? null : ($names[$usage->user_id] ?? null),
                    'feature' => AiUsage::FEATURES[$usage->feature] ?? $usage->feature,
                    'model' => AiModels::SELECTABLE[$usage->model] ?? $usage->model,
                    'input_tokens' => $usage->input_tokens,
                    'output_tokens' => $usage->output_tokens,
                    'cost_eur' => $usage->cost_eur_micro / 1_000_000,
                ])->all(),
                'total' => $page->total(),
                'page' => $page->currentPage(),
                'per_page' => $perPage,
            ],
        ], 200, ['Cache-Control' => 'no-store']);
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
