<?php

namespace App\Domains\Purchasing\Shipments\Transport\Go;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Registering a transport order with GO! (Melding: TAK-0035): service, pickup day and window, both addresses as
 * checked on screen, and the confirmation for units above the limits.
 *
 * @phpstan-import-type GoAddress from GoSettings
 * @phpstan-import-type Registration from GoShipments
 */
final class GoRegisterRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'service' => ['required', 'string', 'in:'.implode(',', array_keys(GoSettings::SERVICES))],
            'pickup_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'pickup_from' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'pickup_to' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/', 'after:pickup_from'],
            'instructions' => ['nullable', 'string', 'max:100'],
            'confirm_oversize' => ['sometimes', 'boolean'],
            'confirm_pending' => ['sometimes', 'boolean'],
        ];
        foreach (['consignor', 'consignee'] as $party) {
            $rules[$party] = ['required', 'array:name,street,house_number,postcode,city,country,phone,email'];
            $rules[$party.'.name'] = ['required', 'string', 'max:40'];
            $rules[$party.'.street'] = ['required', 'string', 'max:60'];
            $rules[$party.'.house_number'] = ['required', 'string', 'max:10'];
            $rules[$party.'.postcode'] = ['required', 'string', 'max:10'];
            $rules[$party.'.city'] = ['required', 'string', 'max:40'];
            $rules[$party.'.country'] = ['required', 'string', 'regex:/^[A-Za-z]{2}$/'];
            $rules[$party.'.phone'] = ['nullable', 'string', 'max:30'];
            $rules[$party.'.email'] = ['nullable', 'email', 'max:80'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['pickup_on' => 'ophaaldag', 'pickup_from' => 'ophalen vanaf', 'pickup_to' => 'ophalen tot', 'consignor.name' => 'naam ophaaladres',
            'consignor.street' => 'straat ophaaladres', 'consignor.house_number' => 'huisnummer ophaaladres', 'consignor.postcode' => 'postcode ophaaladres',
            'consignor.city' => 'plaats ophaaladres', 'consignee.name' => 'naam afleveradres', 'consignee.street' => 'straat afleveradres',
            'consignee.house_number' => 'huisnummer afleveradres', 'consignee.postcode' => 'postcode afleveradres', 'consignee.city' => 'plaats afleveradres'];
    }

    /**
     * @return Registration
     */
    public function registration(): array
    {
        return [
            'service' => $this->string('service')->toString(),
            'pickup_on' => $this->string('pickup_on')->toString(),
            'pickup_from' => $this->string('pickup_from')->toString(),
            'pickup_to' => $this->string('pickup_to')->toString(),
            'instructions' => trim($this->string('instructions')->toString()),
            'consignor' => $this->party('consignor'),
            'consignee' => $this->party('consignee'),
        ];
    }

    /**
     * @return GoAddress
     */
    private function party(string $key): array
    {
        $text = fn (string $field): string => trim($this->string($key.'.'.$field)->toString());

        return [
            'name' => $text('name'), 'street' => $text('street'), 'house_number' => $text('house_number'),
            'postcode' => mb_strtoupper(str_replace(' ', '', $text('postcode'))), 'city' => $text('city'), 'country' => mb_strtoupper($text('country')),
            'phone' => $text('phone'), 'email' => $text('email'),
        ];
    }
}
