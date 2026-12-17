<?php

namespace App\Domains\Backups\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Finishing an upload: the original file name (only shown in the list), the expected size and optionally the content
 * of the matching .hmac file (64 hex characters), so the host can check the integrity.
 */
final class FinishUploadRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'filename' => ['required', 'string', 'max:200'],
            'size' => ['required', 'integer', 'min:1'],
            'hmac' => ['nullable', 'string', 'regex:/^\s*[0-9a-fA-F]{64}\s*$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['filename' => 'bestandsnaam', 'size' => 'grootte', 'hmac' => 'controlebestand (.hmac)'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['hmac.regex' => 'Het .hmac-bestand hoort 64 tekens (0-9, a-f) te bevatten.'];
    }
}
