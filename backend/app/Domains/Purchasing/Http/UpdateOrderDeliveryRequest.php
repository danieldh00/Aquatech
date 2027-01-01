<?php

namespace App\Domains\Purchasing\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of UpdateOrderDeliveryController.
 */
final class UpdateOrderDeliveryRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', 'max:10'],
            'location_id' => ['nullable', 'uuid'],
            'address' => ['nullable', 'array:name,street,postcode,city,country'],
            'address.*' => ['nullable', 'string', 'max:120'],
        ];
    }
}
