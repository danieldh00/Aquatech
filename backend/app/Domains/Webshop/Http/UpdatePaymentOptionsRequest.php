<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\PaymentOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * How customers may pay in the shop.
 */
final class UpdatePaymentOptionsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'online' => ['required', 'boolean'],
            'on_account' => ['required', Rule::in(PaymentOptions::ON_ACCOUNT)],
            'hold_hours' => ['required', 'integer', 'min:1', 'max:'.PaymentOptions::MAX_HOLD_HOURS],
            'payment_reminder' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['online' => 'online betalen', 'on_account' => 'op rekening', 'hold_hours' => 'vasthouden (uren)', 'payment_reminder' => 'betalingsherinnering'];
    }
}
