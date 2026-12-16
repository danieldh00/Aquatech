<?php

namespace App\Domains\Purchasing\Shipments\Transport\Units;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The shipment units of a transport order (Melding: TAK-0035); the list replaces the old one.
 *
 * @phpstan-import-type Unit from ShipmentUnits
 */
final class TransportUnitsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ShipmentUnits::validation('units');
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['units.*.kind' => 'soort', 'units.*.quantity' => 'aantal', 'units.*.length_mm' => 'lengte', 'units.*.width_mm' => 'breedte',
            'units.*.height_mm' => 'hoogte', 'units.*.weight_grams' => 'gewicht', 'units.*.contents' => 'inhoud'];
    }

    /**
     * @return list<Unit>
     */
    public function units(): array
    {
        return ShipmentUnits::clean($this->input('units'));
    }
}
