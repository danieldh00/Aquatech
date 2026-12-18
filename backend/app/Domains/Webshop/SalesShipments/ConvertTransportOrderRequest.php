<?php

namespace App\Domains\Webshop\SalesShipments;

use Illuminate\Foundation\Http\FormRequest;

/** Turns an answered price request into the order; `send` mails it at once. */
final class ConvertTransportOrderRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['send' => ['sometimes', 'boolean']];
    }
}
