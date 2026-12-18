<?php

namespace App\Domains\Archive\Http;

use App\Domains\Archive\ArchiveKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** POST /api/admin/archive/purge: kind, ids, the typed confirmation and the password (plus a two-step code when on). */
final class ArchivePurgeRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(ArchiveKind::KINDS)],
            'ids' => ['required', 'array', 'min:1', 'max:'.ArchiveController::PURGE_MAX],
            'ids.*' => ['uuid'],
            'confirm' => ['required', 'string'],
            'password' => ['required', 'string'],
            'code' => ['nullable', 'string', 'max:20'],
        ];
    }
}
