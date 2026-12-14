<?php

namespace App\Domains\SystemUpdate\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Automatic updating on or off.
 */
final class AutoRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['auto' => ['required', 'boolean']];
    }
}
