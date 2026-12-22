<?php

namespace App\Domains\Webshop\Http\Orders;

use Illuminate\Foundation\Http\FormRequest;

/** The amount the employee saw as due when registering a bank payment (Melding: TAK-0371). */
final class RegisterOrderPaymentRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['due_cents' => ['required', 'integer', 'min:0']];
    }
}
