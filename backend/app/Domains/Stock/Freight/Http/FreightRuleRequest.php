<?php

namespace App\Domains\Stock\Freight\Http;

use App\Domains\Stock\Freight\FreightRules;
use App\Domains\Stock\Freight\FreightSetup;
use App\Domains\Stock\Freight\Percent;
use App\Domains\Stock\Quantity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A freight rule: empty mode (follows the level above), a percentage of the purchase value (empty = the default) or a
 * number of units per freight unit of the setting.
 */
final class FreightRuleRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $units = array_map(static fn (array $unit): string => $unit['key'], app(FreightSetup::class)->config()['units']);
        $perUnit = $this->input('mode') === FreightRules::PER_UNIT;

        return [
            'mode' => ['present', 'nullable', Rule::in(['', FreightRules::PERCENTAGE, FreightRules::PER_UNIT])],
            'pct' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'per_quantity' => [$perUnit ? 'required' : 'nullable', 'numeric', 'decimal:0,4', 'gt:0', 'max:1000000'],
            'unit' => [$perUnit ? 'required' : 'nullable', 'string', Rule::in($units)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['unit.in' => 'Deze vrachteenheid staat niet in de lijst.'];
    }

    /** Article or category, from the route. */
    public static function kindOf(Request $request): string
    {
        return $request->routeIs('stock.categories.freight.*') ? FreightRules::CATEGORY : FreightRules::ARTICLE;
    }

    public function mode(): string
    {
        return $this->string('mode')->toString();
    }

    public function pct(): ?int
    {
        $value = $this->string('pct')->trim()->toString();

        return $value === '' ? null : Percent::parse($value);
    }

    public function perQuantity(): ?int
    {
        $value = $this->string('per_quantity')->trim()->toString();

        return $value === '' ? null : Quantity::parse($value);
    }

    public function unit(): string
    {
        return $this->string('unit')->toString();
    }
}
