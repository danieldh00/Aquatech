<?php

namespace App\Domains\Backups\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Fetching a backup from Google Drive to the server for a restore: the id of the file as the Drive list showed it.
 */
final class FetchDriveRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['file_id' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9_-]+$/']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['file_id' => 'bestand'];
    }
}
