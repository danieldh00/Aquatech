<?php

namespace App\Domains\Account;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The proof for a change of the own two-step verification: the current password and a code.
 */
final class TwoFactorProofRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['password' => ['required', 'string', 'max:1024'], 'code' => ['required', 'string', 'max:64']];
    }
}
