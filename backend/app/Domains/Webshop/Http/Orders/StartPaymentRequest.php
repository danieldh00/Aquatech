<?php

namespace App\Domains\Webshop\Http\Orders;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Start of an online payment. Only the customer (for an order of an account); the return address comes from the settings.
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
        ];
    }
}
