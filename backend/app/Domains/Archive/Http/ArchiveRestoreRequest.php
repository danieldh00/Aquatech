<?php

namespace App\Domains\Archive\Http;

use App\Domains\Archive\ArchiveKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** POST /api/admin/archive/restore: the kind and the ids of the archived records to bring back. */
final class ArchiveRestoreRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['kind' => ['required', Rule::in(ArchiveKind::KINDS)], 'ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['uuid']];
    }
}
