<?php

namespace App\Domains\Adres\Http;

use App\Domains\Adres\AddressText;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Query of the address lookup: postcode, house number and an optional addition, cleaned before they are checked.
 */
final class LookupAddressRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'postcode' => AddressText::postcode($this->string('postcode')->toString()),
            'house_number' => AddressText::houseNumber($this->string('house_number')->toString()),
            'suffix' => AddressText::suffix($this->string('suffix')->toString()),
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'postcode' => ['required', 'string'],
            'house_number' => ['required', 'string'],
            'suffix' => ['nullable', 'string', 'max:6'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'postcode.required' => __('adres.lookup_invalid'),
            'house_number.required' => __('adres.lookup_invalid'),
        ];
    }
}
