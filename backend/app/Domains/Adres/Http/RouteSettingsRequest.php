<?php

namespace App\Domains\Adres\Http;

use Illuminate\Foundation\Http\FormRequest;

/** The route service settings: on or off and an optional new API key. */
final class RouteSettingsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['enabled' => ['required', 'boolean'], 'api_key' => ['sometimes', 'nullable', 'string', 'max:500', 'regex:/^[\x21-\x7E]+$/D']];
    }
}
