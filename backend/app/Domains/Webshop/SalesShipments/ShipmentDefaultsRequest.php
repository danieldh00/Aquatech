<?php

namespace App\Domains\Webshop\SalesShipments;

use Illuminate\Foundation\Http\FormRequest;

/** The order whose address and contact a new shipment starts with. */
final class ShipmentDefaultsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['web_order_id' => ['required', 'uuid']];
    }
}
