<?php

namespace App\Domains\Purchasing\Shipments\Ais;

use Illuminate\Foundation\Http\FormRequest;

/** The AIS stream settings: on or off and an optional new API key. */
final class AisSettingsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['enabled' => ['required', 'boolean'], 'api_key' => ['sometimes', 'nullable', 'string', 'max:200']];
    }
}
