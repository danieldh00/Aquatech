<?php

namespace App\Domains\Purchasing\DeliveryLocations;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A new or changed own delivery location (Melding: TAK-0651).
 */
final class DeliveryLocationRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'street' => ['required', 'string', 'max:120'],
            'postcode' => ['present', 'nullable', 'string', 'max:12'],
            'city' => ['required', 'string', 'max:80'],
            'country' => ['required', 'string', 'regex:/^[A-Za-z]{2}$/'],
            'contact_name' => ['present', 'nullable', 'string', 'max:80'],
            'contact_phone' => ['present', 'nullable', 'string', 'max:40'],
            'extra_work_days' => ['required', 'integer', 'min:0', 'max:'.DeliveryLocation::MAX_EXTRA_DAYS],
            'is_default' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'naam', 'street' => 'straat', 'city' => 'plaats', 'country' => 'land', 'contact_name' => 'contactpersoon', 'contact_phone' => 'telefoon', 'extra_work_days' => 'extra werkdagen'];
    }

    /**
     * The values on one line each; the postcode and the country in capitals.
     *
     * @return array<string, string|int>
     */
    public function values(): array
    {
        $text = fn (string $key): string => trim((string) preg_replace('/\s+/u', ' ', $this->string($key)->toString()));

        return [
            'name' => $text('name'), 'street' => $text('street'), 'postcode' => mb_strtoupper($text('postcode')), 'city' => $text('city'), 'country' => mb_strtoupper($text('country')),
            'contact_name' => $text('contact_name'), 'contact_phone' => $text('contact_phone'), 'extra_work_days' => $this->integer('extra_work_days'),
        ];
    }
}
