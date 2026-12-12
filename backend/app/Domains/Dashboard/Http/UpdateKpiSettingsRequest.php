<?php

namespace App\Domains\Dashboard\Http;

use App\Domains\Dashboard\KpiCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The choice of KPIs: the items in order with on/off, and the period. Keys must be known and not repeated. */
final class UpdateKpiSettingsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'max:'.count(KpiCatalog::all())],
            'items.*.key' => ['required', 'string', 'distinct', Rule::in(array_map(static fn ($kpi): string => $kpi->key, KpiCatalog::all()))],
            'items.*.enabled' => ['required', 'boolean'],
            'period' => ['required', 'string', Rule::in(array_keys(KpiCatalog::PERIODS))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['items' => 'KPI\'s', 'items.*.key' => 'KPI', 'items.*.enabled' => 'aan of uit', 'period' => 'periode'];
    }
}
