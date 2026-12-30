<?php

namespace App\Domains\Auth\Http\Microsoft;

use Illuminate\Foundation\Http\FormRequest;

/** What Microsoft put in the address of the return page: the state and a one-time code, or an error. */
final class CompleteMicrosoftSignInRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['state' => ['required', 'string', 'max:100'], 'code' => ['nullable', 'string', 'max:4096'], 'error' => ['nullable', 'string', 'max:200']];
    }
}
