<?php

namespace App\Domains\Webshop\Http\Accounts;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Sign-in in the shop: e-mail address and password.
 */
final class LoginRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string', 'max:1024'],
        ];
    }

    public function email(): string
    {
        return $this->string('email')->trim()->lower()->value();
    }

    public function password(): string
    {
        return $this->string('password')->value();
    }
}
