<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\Mail\PurchaseOrderMailer;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of SendOrderController.
 */
final class SendOrderRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'to' => ['nullable', 'string', 'max:800'],
            'subject' => ['nullable', 'string', 'max:'.PurchaseOrderMailer::MAX_SUBJECT],
            'text' => ['nullable', 'string', 'max:'.PurchaseOrderMailer::MAX_TEXT],
            'resend' => ['nullable', 'boolean'],
        ];
    }
}
