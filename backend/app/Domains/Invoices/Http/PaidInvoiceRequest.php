<?php

namespace App\Domains\Invoices\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Paid or open again, with an optional payment date; `confirm_online` to put an online paid invoice back to open.
 */
final class PaidInvoiceRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'paid' => ['required', 'boolean'],
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'confirm_online' => ['nullable', 'boolean'],
        ];
    }
}
