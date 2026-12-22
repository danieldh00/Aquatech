<?php

namespace App\Domains\Dashboard;

use App\Domains\Settings\Modules;
use App\Domains\Team\SensitiveData;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The KPIs of the dashboard of an administrator: only those that are on in the setting, whose module is on and whose
 * right the viewer has, in the order of the setting. Beheer gets the whole catalogue to choose from.
 */
final class DashboardKpis
{
    public function __construct(
        private readonly KpiSettings $settings,
        private readonly KpiValues $values,
        private readonly Modules $modules,
    ) {}

    /**
     * The tiles for this user; nothing for someone without `beheer` or while the module dashboard-cijfers is off.
     *
     * @return list<array{key: string, title: string, value: int, unit: string, detail: string, route: string, period?: string}>
     */
    public function for(User $user, ?CarbonImmutable $today = null): array
    {
        if (! $user->hasRight('rapportages.inzien') || ! $this->modules->isOn('dashboard-cijfers')) {
            return [];
        }
        $today ??= CarbonImmutable::now('Europe/Amsterdam');
        $setting = $this->settings->get();
        $tiles = [];
        foreach ($setting['items'] as $item) {
            $kpi = KpiCatalog::find($item['key']);
            if ($kpi === null || ! $item['enabled'] || ! $this->modules->isOn($kpi->module) || ! array_all($kpi->rights, $user->hasRight(...))) {
                continue;
            }
            $tile = ['key' => $kpi->key, 'title' => $kpi->title, ...$this->values->compute($kpi, $setting['period'], $today, ! SensitiveData::hides(SensitiveData::PROJECT, $user)), 'route' => $kpi->route];
            if ($kpi->periodic) {
                $tile['period'] = KpiCatalog::PERIODS[$setting['period']];
            }
            $tiles[] = $tile;
        }

        return $tiles;
    }

    /**
     * What Beheer shows: all KPIs in the order of the setting, whether they are on and whether their module is on.
     *
     * @return array{items: list<array{key: string, title: string, description: string, enabled: bool, available: bool, periodic: bool}>, period: string, periods: array<string, string>}
     */
    public function describe(): array
    {
        $setting = $this->settings->get();
        $items = [];
        foreach ($setting['items'] as $item) {
            $kpi = KpiCatalog::find($item['key']);
            if ($kpi !== null) {
                $items[] = ['key' => $kpi->key, 'title' => $kpi->title, 'description' => $kpi->description, 'enabled' => $item['enabled'], 'available' => $this->modules->isOn($kpi->module), 'periodic' => $kpi->periodic];
            }
        }

        return ['items' => $items, 'period' => $setting['period'], 'periods' => KpiCatalog::PERIODS];
    }
}
