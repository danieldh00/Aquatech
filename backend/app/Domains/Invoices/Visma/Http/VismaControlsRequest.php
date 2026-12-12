<?php

namespace App\Domains\Invoices\Visma\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Pause or resume, and the parts on or off; what is left out stays as it is.
 */
final class VismaControlsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'paused' => ['sometimes', 'boolean'],
            'parts' => ['sometimes', 'array'],
            'parts.invoices' => ['sometimes', 'boolean'],
            'parts.credits' => ['sometimes', 'boolean'],
            'parts.customers' => ['sometimes', 'boolean'],
        ];
    }
}
