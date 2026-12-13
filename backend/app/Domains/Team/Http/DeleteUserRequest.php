<?php

namespace App\Domains\Team\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Deleting an account for good: the administrator types the own password again.
 */
final class DeleteUserRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['password' => ['required', 'string', 'max:200']];
    }
}
