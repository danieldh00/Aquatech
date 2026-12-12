<?php

namespace App\Domains\Invoices\Visma\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Paging of the log: the cursor of the previous page and only failures or not.
 */
final class VismaLogRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'before' => ['nullable', 'string', 'max:80'],
            'errors' => ['nullable', 'in:0,1'],
        ];
    }
}
