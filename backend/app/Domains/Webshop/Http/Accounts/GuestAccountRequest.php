<?php

namespace App\Domains\Webshop\Http\Accounts;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * An account after a guest order (ADR 0091): only a password; name and e-mail address come from the order. The
 * password follows the same rules as registering (ADR 0013).
 */
final class GuestAccountRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', Password::min(12)->max(72)->uncompromised(), 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['password' => 'wachtwoord'];
    }
}
