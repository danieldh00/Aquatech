<?php

namespace App\Domains\Orderpick\Http;

use Illuminate\Foundation\Http\FormRequest;

/** The DPD label of a shipment; `confirm_pending` says that DPD was checked and has no parcel, so a new one may be ordered. */
final class ShipmentLabelRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['confirm_pending' => ['sometimes', 'boolean']];
    }
}
