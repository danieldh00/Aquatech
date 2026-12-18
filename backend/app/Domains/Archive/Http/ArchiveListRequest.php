<?php

namespace App\Domains\Archive\Http;

use App\Domains\Archive\ArchiveKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** GET /api/admin/archive/list: one kind, an optional search text and a page. */
final class ArchiveListRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(ArchiveKind::KINDS)],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
