<?php

namespace App\Domains\Website\Archive;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** GET /api/website/archive: what to search for, which kind, and the page. */
final class ArchiveListRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'kind' => ['nullable', 'string', Rule::in(array_keys(WebsiteArchive::labels()))],
            'page' => ['nullable', 'integer', 'between:1,100000'],
        ];
    }
}
