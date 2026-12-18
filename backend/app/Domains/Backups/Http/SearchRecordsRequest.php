<?php

namespace App\Domains\Backups\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Searching records in the open source: a search text (name, number, code, e-mail) within one kind.
 */
final class SearchRecordsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['q' => ['nullable', 'string', 'max:100']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['q' => 'zoektekst'];
    }
}
