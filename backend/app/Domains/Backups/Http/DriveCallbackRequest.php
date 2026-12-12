<?php

namespace App\Domains\Backups\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * What Google put on the return page: code and state, or an error when the user stopped or refused.
 */
final class DriveCallbackRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'state' => ['required', 'string', 'max:100'],
            'code' => ['required_without:error', 'nullable', 'string', 'max:2000'],
            'error' => ['nullable', 'string', 'max:100'],
        ];
    }
}
