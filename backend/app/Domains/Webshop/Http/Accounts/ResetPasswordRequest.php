<?php

namespace App\Domains\Webshop\Http\Accounts;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * A new password with the one-time token from the mail; the password follows the rules of ADR 0013.
 */
final class ResetPasswordRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:200'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', Password::min(12)->max(72)->uncompromised(), 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['email' => 'e-mailadres', 'password' => 'wachtwoord'];
    }

    public function email(): string
    {
        return $this->string('email')->trim()->lower()->value();
    }

    public function token(): string
    {
        return $this->string('token')->value();
    }

    public function password(): string
    {
        return $this->string('password')->value();
    }
}
