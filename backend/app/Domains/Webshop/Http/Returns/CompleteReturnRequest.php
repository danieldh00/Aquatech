<?php

namespace App\Domains\Webshop\Http\Returns;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of CompleteReturnController.
 */
final class CompleteReturnRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'restock' => ['required', 'boolean'],
            'refund_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }
}
