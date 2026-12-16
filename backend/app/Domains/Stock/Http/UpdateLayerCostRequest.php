<?php

namespace App\Domains\Stock\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The purchase price per unit (cents, excluding VAT) of a layer whose price was unknown.
 */
final class UpdateLayerCostRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['unit_cost_cents' => ['required', 'integer', 'min:0', 'max:100000000']];
    }

    public function unitCostCents(): int
    {
        return $this->integer('unit_cost_cents');
    }
}
