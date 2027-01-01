<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderPlacer;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\ShippingSettings;
use App\Domains\Webshop\ShopPricer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A new order from the shop. Addresses are checked by the shop (PDOK) before they come here; the API checks the shape.
 * The shipping price comes from the shipping rules of the shop (ADR 0046); product prices never come from the shop.
 *
 * @phpstan-import-type NewOrder from OrderPlacer
 * @phpstan-import-type Address from OrderPlacer
 * @phpstan-import-type Eta from OrderPlacer
 */
final class PlaceOrderRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['present', 'nullable', 'uuid'],
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            ...self::addressRules('address', true),
            ...self::addressRules('billing_address', false),
            'shipping_method' => ['required', 'string', Rule::in(WebOrder::SHIPPING_METHODS)],
            'shipping_excl_cents' => ['required', 'integer', 'min:0', 'max:100000'],
            'payment_method' => ['required', 'string', Rule::in(WebOrder::PAYMENT_METHODS)],
            // Paid in advance by bank transfer; only with payment method online (Melding: TAK-0660).
            'bank_transfer' => ['sometimes', 'boolean'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            // The shop asks to shift the VAT to the buyer; the API decides (ADR 0092).
            'vat_shift' => ['sometimes', 'boolean'],
            // VAT number typed at checkout by a private customer: checked and kept as evidence, the VAT does not change.
            'vat_number' => ['nullable', 'string', 'max:40'],
            // Dropshipping with an own packing slip (ADR 0093): the shipping mail also goes to this address.
            'dropshipping' => ['sometimes', 'boolean'],
            'dropship_proof_email' => ['nullable', 'required_if_accepted:dropshipping', 'string', 'email:rfc', 'max:254'],
            // The indicative delivery time the shop showed (old data.shipping.eta); the shop computes it from the catalogue feed.
            'eta' => ['sometimes', 'nullable', 'array:text,min,max,day_type'],
            'eta.text' => ['required_with:eta', 'string', 'max:40'],
            'eta.min' => ['present_with:eta', 'nullable', 'integer', 'min:0', 'max:'.ShippingSettings::MAX_LEAD_DAYS],
            'eta.max' => ['present_with:eta', 'nullable', 'integer', 'min:0', 'max:'.ShippingSettings::MAX_LEAD_DAYS, 'gte:eta.min'],
            'eta.day_type' => ['present_with:eta', 'nullable', 'string', Rule::in(['calendar', 'working'])],
            'lines' => ['required', 'array', 'min:1', 'max:'.ShopPricer::MAX_LINES],
            'lines.*' => ['array:code,qty'],
            'lines.*.code' => ['required', 'string', 'max:60'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:'.ShopPricer::MAX_QTY],
        ];
    }

    /**
     * The Idempotency-Key header (ADR 0090): 8 to 200 characters of letters, digits and `-_:.`; anything else is 422.
     */
    public function idempotencyKey(): ?string
    {
        $key = $this->header('Idempotency-Key');
        if (! is_string($key) || $key === '') {
            return null;
        }
        if (preg_match('/^[A-Za-z0-9_\-:.]{8,200}$/', $key) !== 1) {
            throw ValidationException::withMessages(['idempotency_key' => __('webshop.idempotency_key_invalid')]);
        }

        return $key;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function addressRules(string $field, bool $required): array
    {
        return [
            $field => $required ? ['required', 'array:name,company,street,house_number,postcode,city,country'] : ['sometimes', 'nullable', 'array:name,company,street,house_number,postcode,city,country'],
            $field.'.name' => ['required_with:'.$field, 'string', 'max:160'],
            $field.'.company' => ['sometimes', 'nullable', 'string', 'max:160'],
            $field.'.street' => ['required_with:'.$field, 'string', 'max:160'],
            $field.'.house_number' => ['required_with:'.$field, 'string', 'max:20'],
            $field.'.postcode' => ['required_with:'.$field, 'string', 'max:12'],
            $field.'.city' => ['required_with:'.$field, 'string', 'max:100'],
            $field.'.country' => ['required_with:'.$field, 'string', 'size:2', 'alpha'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'naam', 'email' => 'e-mailadres', 'phone' => 'telefoon', 'address' => 'afleveradres',
            'billing_address' => 'factuuradres', 'shipping_method' => 'verzendmethode', 'shipping_excl_cents' => 'verzendkosten',
            'payment_method' => 'betaalwijze', 'note' => 'opmerking', 'lines' => 'regels', 'dropship_proof_email' => 'e-mailadres voor het afleverbewijs',
        ];
    }

    /**
     * @return NewOrder
     */
    public function order(): array
    {
        $lines = [];
        foreach ((array) $this->input('lines', []) as $line) {
            if (is_array($line) && is_string($line['code'] ?? null) && is_numeric($line['qty'] ?? null)) {
                $lines[] = ['code' => $line['code'], 'qty' => (int) $line['qty']];
            }
        }
        $customerId = $this->input('customer_id');

        return [
            'customer_id' => is_string($customerId) ? $customerId : null,
            'name' => $this->string('name')->trim()->value(),
            'email' => $this->string('email')->trim()->lower()->value(),
            'phone' => $this->filled('phone') ? $this->string('phone')->trim()->value() : null,
            'address' => $this->address('address') ?? ['name' => '', 'street' => '', 'house_number' => '', 'postcode' => '', 'city' => '', 'country' => 'NL'],
            'billing_address' => $this->address('billing_address'),
            'shipping_method' => $this->string('shipping_method')->value(),
            'shipping_excl_cents' => $this->integer('shipping_excl_cents'),
            'payment_method' => $this->string('payment_method')->value(),
            'note' => $this->filled('note') ? $this->string('note')->trim()->value() : null,
            'dropship_proof_email' => $this->boolean('dropshipping') ? $this->string('dropship_proof_email')->trim()->lower()->value() : null,
            'lines' => $lines,
            'vat_shift' => $this->boolean('vat_shift'),
            'vat_number' => $this->filled('vat_number') ? $this->string('vat_number')->trim()->value() : null,
            'eta' => $this->eta(),
        ];
    }

    /**
     * The delivery time snapshot, or null when the shop sent none.
     *
     * @return Eta|null
     */
    private function eta(): ?array
    {
        $value = $this->input('eta');
        if (! is_array($value) || ! is_string($value['text'] ?? null)) {
            return null;
        }
        $days = static fn (mixed $number): ?int => is_numeric($number) ? (int) $number : null;
        $min = $days($value['min'] ?? null);
        $max = $days($value['max'] ?? null);
        $type = $value['day_type'] ?? null;

        return [
            'text' => trim($value['text']),
            'min' => $min !== null && $max !== null ? $min : null,
            'max' => $min !== null && $max !== null ? $max : null,
            'day_type' => is_string($type) ? $type : null,
        ];
    }

    /**
     * @return Address|null
     */
    private function address(string $field): ?array
    {
        $value = $this->input($field);
        if (! is_array($value)) {
            return null;
        }
        $text = fn (string $key): string => is_string($value[$key] ?? null) ? trim($value[$key]) : '';

        return [
            'name' => $text('name'),
            'company' => $text('company') === '' ? null : $text('company'),
            'street' => $text('street'),
            'house_number' => $text('house_number'),
            'postcode' => strtoupper($text('postcode')),
            'city' => $text('city'),
            'country' => strtoupper($text('country')),
        ];
    }
}
