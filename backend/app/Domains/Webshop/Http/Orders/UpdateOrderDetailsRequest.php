<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderPlacer;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The delivery address, e-mail address and phone number of an order (Melding: TAK-0544). The right to change orders
 * always comes with the contact details, so there is nothing to leave out here.
 *
 * @phpstan-import-type Address from OrderPlacer
 */
final class UpdateOrderDetailsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...PlaceOrderRequest::addressRules('address', true),
            'email' => ['present', 'nullable', 'string', 'email:rfc', 'max:254'],
            'phone' => ['present', 'nullable', 'string', 'max:40'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'address' => 'afleveradres', 'address.name' => 'naam', 'address.company' => 'bedrijf', 'address.street' => 'straat', 'address.house_number' => 'huisnummer',
            'address.postcode' => 'postcode', 'address.city' => 'plaats', 'address.country' => 'land', 'email' => 'e-mailadres', 'phone' => 'telefoon',
        ];
    }

    /**
     * @return array{address: Address, email: string, phone: string|null}
     */
    public function details(): array
    {
        $text = fn (string $key): string => $this->string($key)->trim()->value();

        return ['address' => [
            'name' => $text('address.name'),
            'company' => $text('address.company') === '' ? null : $text('address.company'),
            'street' => $text('address.street'),
            'house_number' => $text('address.house_number'),
            'postcode' => strtoupper($text('address.postcode')),
            'city' => $text('address.city'),
            'country' => strtoupper($text('address.country')),
        ], 'email' => mb_strtolower($text('email')), 'phone' => $text('phone') === '' ? null : $text('phone')];
    }
}
