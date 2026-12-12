<?php

namespace App\Domains\Invoices\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The period of the export to the bookkeeping, and whether only invoices that were not exported before.
 */
final class ExportInvoicesRequest extends FormRequest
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
        ];
    }
}
