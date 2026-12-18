<?php

namespace App\Domains\Purchasing\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of RecognizeConversationController.
 */
final class RecognizeConversationRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'text' => ['nullable', 'string', 'max:5000'],
            'supplier_id' => ['nullable', 'uuid'],
        ];
    }
}
