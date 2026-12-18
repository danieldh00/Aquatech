<?php

namespace App\Domains\Purchasing\Shipments;

use Illuminate\Foundation\Http\FormRequest;

/** A PDF for a shipment (at most MAX_KILOBYTES) with an optional name. */
final class StoreShipmentDocumentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'max:'.ShipmentDocumentController::MAX_KILOBYTES], 'name' => ['sometimes', 'nullable', 'string', 'max:120']];
    }
}
