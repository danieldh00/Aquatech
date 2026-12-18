<?php

namespace App\Domains\Backups\Http;

use App\Domains\Backups\BackupHost;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Starting an upload of a backup file: the size in bytes (at most 4 GB), so the server can check the free space first.
 */
final class StartUploadRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['size' => ['required', 'integer', 'min:1', 'max:'.BackupHost::MAX_UPLOAD_BYTES]];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['size' => 'grootte'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['size.max' => 'Een back-up mag hoogstens 4 GB zijn.'];
    }
}
