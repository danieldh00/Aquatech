<?php

namespace App\Domains\Backups\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Restoring one record from the open source: the own password again (live data is overwritten).
 */
final class RestoreRecordRequest extends FormRequest
{
    use ChecksPassword;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['password' => ['required', 'string', 'max:200']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['password' => 'wachtwoord'];
    }
}
