<?php

namespace App\Domains\Purchasing\Shipments;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of ShipmentLegController.
 */
final class ShipmentLegRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'legs' => ['present', 'array', 'max:6'],
            'legs.*.load_port' => ['nullable', 'string', 'max:80'],
            'legs.*.discharge_port' => ['nullable', 'string', 'max:80'],
            'legs.*.vessel' => ['nullable', 'string', 'max:80'],
            'legs.*.vessel_imo' => ['nullable', 'string', 'max:10'],
            'legs.*.departure_on' => ['nullable', 'date_format:Y-m-d'],
            'legs.*.arrival_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
