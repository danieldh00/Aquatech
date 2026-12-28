<?php

namespace App\Domains\Webshop\Http\Orders;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Cancelling an order: whether the customer gets a mail about it, with an optional reason in it (Melding: TAK-0544).
 */
final class CancelOrderRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['send_mail' => ['sometimes', 'boolean'], 'reason' => ['sometimes', 'nullable', 'string', 'max:500']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['reason' => 'reden'];
    }
}
