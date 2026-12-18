<?php

namespace App\Domains\Webshop\SalesShipments;

use Illuminate\Foundation\Http\FormRequest;

/** The sales shipments of one webshop order or one quote (both optional). */
final class ListSalesShipmentsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['web_order_id' => ['nullable', 'uuid'], 'quote_id' => ['nullable', 'uuid']];
    }
}
