<?php

namespace App\Domains\Purchasing\Shipments\Transport\Go;

use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The GO! Express link as Beheer saves it (Melding: TAK-0035). An empty password keeps the stored one.
 */
final class GoSettingsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $mm = ['nullable', 'integer', 'min:1', 'max:'.GoSettings::MAX_MM];
        $grams = ['nullable', 'integer', 'min:1', 'max:'.GoSettings::MAX_GRAMS];

        return [
            'enabled' => ['required', 'boolean'],
            'test' => ['required', 'boolean'],
            'username' => ['present', 'nullable', 'string', 'max:60'],
            'password' => ['sometimes', 'nullable', 'string', 'max:100'],
            'customer_id' => ['present', 'nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9 ]*$/'],
            'responsible_station' => ['present', 'nullable', 'string', 'regex:/^([A-Za-z0-9]{3})?$/'],
            'supplier_id' => ['present', 'nullable', 'uuid'],
            'default_service' => ['required', 'string', 'in:'.implode(',', array_keys(GoSettings::SERVICES))],
            'pickup_from' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'pickup_to' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/', 'after:pickup_from'],
            'address' => ['required', 'array:name,street,house_number,postcode,city,country,phone,email'],
            'address.name' => ['present', 'nullable', 'string', 'max:40'],
            'address.street' => ['present', 'nullable', 'string', 'max:60'],
            'address.house_number' => ['present', 'nullable', 'string', 'max:10'],
            'address.postcode' => ['present', 'nullable', 'string', 'max:10'],
            'address.city' => ['present', 'nullable', 'string', 'max:40'],
            'address.country' => ['present', 'nullable', 'string', 'regex:/^([A-Za-z]{2})?$/'],
            'address.phone' => ['present', 'nullable', 'string', 'max:30'],
            'address.email' => ['present', 'nullable', 'email', 'max:80'],
            'services' => ['present', 'array', 'max:'.count(GoSettings::SERVICES)],
            'services.*' => ['array:key,code,max_girth_mm,max_length_mm,max_weight_grams,max_pallet_weight_grams'],
            'services.*.key' => ['required', 'string', 'in:'.implode(',', array_keys(GoSettings::SERVICES))],
            'services.*.code' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9_-]*$/'],
            'services.*.max_girth_mm' => $mm,
            'services.*.max_length_mm' => $mm,
            'services.*.max_weight_grams' => $grams,
            'services.*.max_pallet_weight_grams' => $grams,
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $supplier = $this->input('supplier_id');
                if ($validator->errors()->isEmpty() && is_string($supplier) && app(SupplierDirectory::class)->contact($supplier) === null) {
                    $validator->errors()->add('supplier_id', 'Deze transporteur bestaat niet.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['username' => 'gebruikersnaam', 'password' => 'wachtwoord', 'customer_id' => 'klantnummer', 'responsible_station' => 'station',
            'supplier_id' => 'transporteur', 'pickup_from' => 'ophalen vanaf', 'pickup_to' => 'ophalen tot', 'address.email' => 'e-mailadres'];
    }

    /**
     * @return array<array-key, mixed>
     */
    public function config(): array
    {
        return [
            ...$this->safe()->except(['password']),
            'enabled' => $this->boolean('enabled'),
            'test' => $this->boolean('test'),
        ];
    }

    public function password(): ?string
    {
        $password = $this->input('password');

        return is_string($password) ? $password : null;
    }
}
