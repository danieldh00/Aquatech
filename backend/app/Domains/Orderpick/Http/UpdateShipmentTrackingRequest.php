<?php

namespace App\Domains\Orderpick\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The tracking code of a shipment, typed by hand (own transport, pallet, a parcel sent by another carrier). Empty clears it.
 */
final class UpdateShipmentTrackingRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['tracking_code' => ['present', 'nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9._\\- ]*$/']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['tracking_code' => 'volgcode'];
    }

    /** The cleaned code, or null for none. */
    public function code(): ?string
    {
        $code = trim($this->string('tracking_code')->toString());

        return $code === '' ? null : $code;
    }
}
