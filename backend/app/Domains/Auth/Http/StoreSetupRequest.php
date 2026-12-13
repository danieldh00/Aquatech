<?php

namespace App\Domains\Auth\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Input of the first-start screen: the setup code plus the owner's details (same password rule as a change).
 */
final class StoreSetupRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:200'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::min(12)->max(72)->uncompromised()],
        ];
    }
}
