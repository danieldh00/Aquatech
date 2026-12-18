<?php

namespace App\Domains\Articles\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of ListCodeConversionController.
 */
final class ListCodeConversionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['after' => ['nullable', 'string', 'max:60']];
    }
}
