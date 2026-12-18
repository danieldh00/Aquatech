<?php

namespace App\Domains\Backups\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Disconnecting the Drive copy stops the off-server copies, so it asks the own password again (TAK-0192, S-03).
 */
final class DisconnectDriveRequest extends FormRequest
{
    use ChecksPassword;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['password' => ['required', 'string', 'max:200']];
    }
}
