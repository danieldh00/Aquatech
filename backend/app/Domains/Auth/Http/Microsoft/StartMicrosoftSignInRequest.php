<?php

namespace App\Domains\Auth\Http\Microsoft;

use Illuminate\Foundation\Http\FormRequest;

/** Start of a sign-in with Microsoft: "Ingelogd blijven", the page to return to, and whether to choose an account. */
final class StartMicrosoftSignInRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['remember' => ['boolean'], 'choose' => ['boolean'], 'back' => ['nullable', 'string', 'max:500']];
    }
}
