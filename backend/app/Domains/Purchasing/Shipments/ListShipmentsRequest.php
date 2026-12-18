<?php

namespace App\Domains\Purchasing\Shipments;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of ListShipmentsController.
 */
final class ListShipmentsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['status' => ['sometimes', 'in:'.implode(',', Shipment::STATUSES).',open']];
    }
}
