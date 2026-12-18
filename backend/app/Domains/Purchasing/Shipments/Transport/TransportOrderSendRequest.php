<?php

namespace App\Domains\Purchasing\Shipments\Transport;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input for mailing a transport order: optional recipients, subject and text (the draft is used for what is empty).
 */
final class TransportOrderSendRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['to' => ['sometimes', 'nullable', 'string', 'max:400'], 'subject' => ['sometimes', 'nullable', 'string', 'max:200'], 'text' => ['sometimes', 'nullable', 'string', 'max:5000'], 'resend' => ['sometimes', 'boolean']];
    }
}
