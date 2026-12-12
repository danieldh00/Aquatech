<?php

namespace App\Domains\Stock\Freight\Http;

use App\Domains\Stock\Freight\FreightSetup;
use App\Domains\Stock\Freight\Percent;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The freight setting: default percentage (0-100, two decimals) and at most 30 units with a name and loading metres.
 *
 * @phpstan-import-type FreightUnit from FreightSetup
 */
final class FreightSettingsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'default_pct' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'units' => ['present', 'array', 'max:'.FreightSetup::MAX_UNITS],
            'units.*' => ['array:key,label,ldm'],
            'units.*.key' => ['nullable', 'string', 'max:40'],
            'units.*.label' => ['required', 'string', 'max:40'],
            'units.*.ldm' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:100'],
        ];
    }

    public function defaultPct(): int
    {
        return Percent::parse($this->string('default_pct')->toString()) ?? FreightSetup::DEFAULT_PCT_BP;
    }

    /**
     * @return list<FreightUnit>
     */
    public function units(): array
    {
        return FreightSetup::cleanUnits($this->input('units', []));
    }
}
