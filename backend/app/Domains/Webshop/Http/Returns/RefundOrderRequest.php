<?php

namespace App\Domains\Webshop\Http\Returns;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of RefundOrderController.
 */
final class RefundOrderRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount_cents' => ['required', 'integer', 'min:1', 'max:100000000'],
            'note' => ['nullable', 'string', 'max:200'],
        ];
    }
}
