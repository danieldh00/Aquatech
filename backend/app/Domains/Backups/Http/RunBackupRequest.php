<?php

namespace App\Domains\Backups\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * "Nu back-up maken": a full backup (starts a new chain) or an incremental one on the newest chain.
 */
final class RunBackupRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['kind' => ['required', 'string', 'in:volledig,incrementeel']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['kind' => 'soort'];
    }
}
