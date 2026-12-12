<?php

namespace App\Domains\Webshop\Http\Orders;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Start of an online payment: where the provider sends the visitor back to (a page of the shop).
 */
final class StartPaymentRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['sometimes', 'nullable', 'uuid'],
            'redirect_url' => ['required', 'string', 'max:500', 'url:https,http'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['redirect_url' => 'terugkeeradres'];
    }
}
