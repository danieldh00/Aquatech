<?php

namespace App\Domains\Invoices\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The invoices that went to the bookkeeping.
 */
final class MarkExportedRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'only_new' => ['nullable', 'boolean'],
            // The header X-Exported-At of the downloaded file.
            'exported_at' => ['required', 'date'],
        ];
    }
}
