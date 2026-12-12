<?php

namespace App\Domains\Invoices\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Sending an invoice: one address, optionally an own subject and text.
 */
final class SendInvoiceRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'to' => ['required', 'email:rfc', 'max:254'],
            'subject' => ['nullable', 'string', 'max:200', 'not_regex:/[\r\n]/'],
            'text' => ['nullable', 'string', 'max:4000'],
        ];
    }
}
