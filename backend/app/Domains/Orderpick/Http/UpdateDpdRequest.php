<?php

namespace App\Domains\Orderpick\Http;

use App\Domains\Orderpick\Dpd\DpdSettings;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The DPD connection. The password is optional: empty keeps the stored one.
 *
 * @phpstan-import-type DpdConfig from DpdSettings
 */
final class UpdateDpdRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'test' => ['required', 'boolean'],
            'delis_id' => ['present', 'nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9]*$/'],
            'password' => ['sometimes', 'nullable', 'string', 'max:100'],
            'depot' => ['present', 'nullable', 'string', 'regex:/^(\d{4})?$/'],
            'sender' => ['required', 'array:name,street,postcode,city,phone,email'],
            'sender.name' => ['present', 'nullable', 'string', 'max:35'],
            'sender.street' => ['present', 'nullable', 'string', 'max:60'],
            'sender.postcode' => ['present', 'nullable', 'string', 'max:9'],
            'sender.city' => ['present', 'nullable', 'string', 'max:35'],
            'sender.phone' => ['present', 'nullable', 'string', 'max:30'],
            'sender.email' => ['present', 'nullable', 'email', 'max:50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'delis_id' => 'Delis ID', 'password' => 'wachtwoord', 'depot' => 'depot', 'sender.name' => 'naam afzender',
            'sender.street' => 'straat en huisnummer', 'sender.postcode' => 'postcode', 'sender.city' => 'plaats',
            'sender.phone' => 'telefoon', 'sender.email' => 'e-mailadres',
        ];
    }

    /**
     * @return DpdConfig
     */
    public function config(): array
    {
        $text = fn (string $key): string => is_string($this->input($key)) ? trim($this->input($key)) : '';

        return [
            'enabled' => $this->boolean('enabled'),
            'test' => $this->boolean('test'),
            'delis_id' => $text('delis_id'),
            'depot' => $text('depot'),
            'sender' => [
                'name' => $text('sender.name'), 'street' => $text('sender.street'), 'postcode' => $text('sender.postcode'),
                'city' => $text('sender.city'), 'phone' => $text('sender.phone'), 'email' => $text('sender.email'),
            ],
        ];
    }

    public function password(): ?string
    {
        $password = $this->input('password');

        return is_string($password) ? $password : null;
    }
}
