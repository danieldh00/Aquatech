<?php

namespace App\Domains\Backups\Pull\Http;

use Illuminate\Foundation\Http\FormRequest;

/** GET /api/backups/latest: `kind` is `dump` (the nightly dump) or `base` (base backup + WAL for a replay). */
final class LatestBackupRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['kind' => ['required', 'string', 'in:dump,base']];
    }
}
