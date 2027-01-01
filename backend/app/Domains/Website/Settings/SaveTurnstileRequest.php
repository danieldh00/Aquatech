<?php

namespace App\Domains\Website\Settings;

use Illuminate\Foundation\Http\FormRequest;

/** PUT /api/website/settings/turnstile */
final class SaveTurnstileRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'key' => ['required', 'string', 'regex:/^[\w-]{10,100}$/D'],
            'secret' => ['required', 'string', 'regex:/^[\w-]{10,200}$/D', 'different:key'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['key' => 'sitesleutel', 'secret' => 'geheime sleutel'];
    }
}
