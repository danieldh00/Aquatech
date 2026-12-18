<?php

namespace App\Domains\Webshop\Http\Orders;

use Illuminate\Validation\Rule;

/**
 * Confirms a sales order entered by hand (TAK-0040): the lines and delivery of the price preview plus where the order
 * came from, the customer's reference and the internal notes. The delivery address is optional (default: the customer card).
 */
final class StoreManualOrderRequest extends PriceManualOrderRequest
{
    /** The channels staff enter an order for; the shop and quotes have their own flows. */
    public const array SOURCES = ['whatsapp', 'telefoon', 'email', 'balie'];

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...self::entryRules(),
            'source' => ['required', 'string', Rule::in(self::SOURCES)],
            'customer_reference' => ['nullable', 'string', 'max:80'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'desired_on' => ['nullable', 'date_format:Y-m-d'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
            'source_message' => ['nullable', 'string', 'max:4000'],
            'send_confirmation' => ['sometimes', 'boolean'],
            'draft_id' => ['nullable', 'uuid'],
            'address' => ['nullable', 'array:street,house_number,postcode,city,country'],
            'address.street' => ['required_with:address', 'string', 'max:160'],
            'address.house_number' => ['nullable', 'string', 'max:20'],
            'address.postcode' => ['required_with:address', 'string', 'max:12'],
            'address.city' => ['required_with:address', 'string', 'max:80'],
            'address.country' => ['nullable', 'string', 'size:2'],
        ];
    }

    /**
     * @return array{source: string, customer_reference: string|null, contact_person: string|null, desired_on: string|null, internal_note: string|null, source_message: string|null, send_confirmation: bool, address: array<string, string>|null, draft_id: string|null}
     */
    public function details(): array
    {
        $address = null;
        if ($this->filled('address')) {
            $address = [];
            foreach (['street', 'house_number', 'postcode', 'city', 'country'] as $key) {
                $value = $this->input('address.'.$key);
                $address[$key] = is_string($value) ? trim($value) : '';
            }
            $address['country'] = $address['country'] === '' ? 'NL' : mb_strtoupper($address['country']);
            $address['postcode'] = mb_strtoupper($address['postcode']);
        }

        return [
            'source' => $this->string('source')->toString(),
            'customer_reference' => $this->nullableText('customer_reference'),
            'contact_person' => $this->nullableText('contact_person'),
            'desired_on' => $this->nullableText('desired_on'),
            'internal_note' => $this->nullableText('internal_note'),
            'source_message' => $this->nullableText('source_message'),
            'send_confirmation' => $this->boolean('send_confirmation', true),
            'address' => $address,
            'draft_id' => $this->nullableText('draft_id'),
        ];
    }

    private function nullableText(string $key): ?string
    {
        $value = $this->input($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
