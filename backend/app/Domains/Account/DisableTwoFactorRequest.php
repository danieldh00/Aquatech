<?php

namespace App\Domains\Account;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of DisableTwoFactorController.
 */
final class DisableTwoFactorRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['password' => ['required', 'string', 'max:1024'], 'code' => ['required', 'string', 'max:64']];
    }
}
