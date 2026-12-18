<?php

namespace App\Domains\Purchasing\Shipments;

use Illuminate\Foundation\Http\FormRequest;

/** Whether a shipment document goes along with the transport order. */
final class UpdateShipmentDocumentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['with_transport_order' => ['required', 'boolean']];
    }
}
