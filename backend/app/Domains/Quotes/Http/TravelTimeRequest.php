<?php

namespace App\Domains\Quotes\Http;

use Illuminate\Foundation\Http\FormRequest;

/** The work address of a quote whose travel is looked up. */
final class TravelTimeRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['address' => ['required', 'string', 'max:400']];
    }
}
