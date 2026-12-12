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
            'postcode' => AddressText::postcode($this->text('postcode')),
            'house_number' => AddressText::houseNumber($this->text('house_number')),
            'suffix' => AddressText::suffix($this->text('suffix')),
        ]);
    }

    /**
     * One query value as plain text; a missing value or an array becomes an empty string.
     */
    private function text(string $key): string
    {
        $value = $this->query($key);

        return is_string($value) ? $value : '';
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
