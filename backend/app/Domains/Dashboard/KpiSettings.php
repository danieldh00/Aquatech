<?php

namespace App\Domains\Dashboard;

use App\Domains\Settings\Settings;

/**
 * The setting `dashboardKpis` (Beheer > Modules): which KPIs are on, in which order, and the period for those that
 * follow one. Always complete: unknown keys and doubles fall away, a KPI that is missing comes last with its default
 * (so a new KPI shows up without the administrator doing anything).
 */
final class KpiSettings
{
    public const string KEY = 'dashboardKpis';

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return array{items: list<array{key: string, enabled: bool}>, period: string}
     */
    public function get(): array
    {
        return self::sanitize($this->settings->array(self::KEY));
    }

    /**
     * Stores a choice (cleaned first) and returns what applies now.
     *
     * @return array{items: list<array{key: string, enabled: bool}>, period: string}
     */
    public function save(mixed $raw): array
    {
        $clean = self::sanitize($raw);
        $this->settings->set(self::KEY, $clean);

        return $clean;
    }

    /**
     * @return array{items: list<array{key: string, enabled: bool}>, period: string}
     */
    public static function sanitize(mixed $raw): array
    {
        $source = is_array($raw) ? $raw : [];
        $seen = [];
        $items = [];
        foreach (is_array($source['items'] ?? null) ? $source['items'] : [] as $entry) {
            $definition = is_array($entry) && is_string($entry['key'] ?? null) ? KpiCatalog::find($entry['key']) : null;
            if ($definition === null || isset($seen[$definition->key])) {
                continue;
            }
            $seen[$definition->key] = true;
            $items[] = ['key' => $definition->key, 'enabled' => is_bool($entry['enabled'] ?? null) ? $entry['enabled'] : $definition->enabled];
        }
        foreach (KpiCatalog::all() as $definition) {
            if (! isset($seen[$definition->key])) {
                $items[] = ['key' => $definition->key, 'enabled' => $definition->enabled];
            }
        }
        $period = $source['period'] ?? null;

        return ['items' => $items, 'period' => is_string($period) && isset(KpiCatalog::PERIODS[$period]) ? $period : KpiCatalog::DEFAULT_PERIOD];
    }
}
