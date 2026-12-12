<?php

namespace App\Domains\Dashboard\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Dashboard\DashboardKpis;
use App\Domains\Dashboard\KpiSettings;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/** Saves the choice of KPIs and answers with what Beheer shows. The audit log names the KPIs that are on. */
final class UpdateKpiSettingsController
{
    public function __invoke(UpdateKpiSettingsRequest $request, KpiSettings $settings, DashboardKpis $kpis, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $saved = $settings->save(['items' => $request->input('items'), 'period' => $request->input('period')]);
        $on = array_map(static fn (array $item): string => $item['key'], array_values(array_filter($saved['items'], static fn (array $item): bool => $item['enabled'])));
        $audit->record('dashboard_kpis.updated', $actor->id, ['on' => implode(',', $on), 'period' => $saved['period']]);

        return new JsonResponse($kpis->describe());
    }
}
