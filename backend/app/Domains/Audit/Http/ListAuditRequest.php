<?php

namespace App\Domains\Audit\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of ListAuditController.
 */
final class ListAuditRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:80'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
