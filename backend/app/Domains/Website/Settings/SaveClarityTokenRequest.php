<?php

namespace App\Domains\Website\Settings;

use Illuminate\Foundation\Http\FormRequest;

/** The token with which Clarity gives its figures. */
final class SaveClarityTokenRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['token' => ['required', 'string', 'max:4000', 'regex:/^[\w-]+\.[\w-]+\.[\w-]+$/D']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['token' => 'token'];
    }
}
