<?php

namespace App\Domains\Purchasing\Shipments\Transport;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Input of a transport order; every field is optional on an update except that a new order needs a carrier. The right
 * `voorraad` is checked by the route.
 */
final class TransportOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $short = static fn (int $max): array => ['sometimes', 'nullable', 'string', 'max:'.$max];
        $create = $this->isMethod('POST');

        return [
            'supplier_id' => [$create ? 'required' : 'sometimes', 'uuid'],
            // Only cancelling comes from the client; sent and invoiced follow from mailing and from entering the invoice amount.
            'status' => ['sometimes', Rule::in([TransportOrder::CANCELLED])],
            'carrier_called' => ['sometimes', 'boolean'],
            // Only when making an order for a sales shipment: a price request instead of an order (TAK-0034).
            'kind' => ['sometimes', Rule::in([TransportOrder::KIND_ORDER, TransportOrder::KIND_QUOTE])],
            'service' => $short(200),
            'amount_cents' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'invoiced_cents' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'pickup_location' => $short(200),
            'pickup_times' => $short(200),
            'delivery_to' => $short(1000),
            'delivery_times' => $short(200),
            'notes' => $short(4000),
        ];
    }

    /**
     * The fields; an empty text becomes '' (the columns are not nullable).
     *
     * @return array<string, mixed>
     */
    public function fields(): array
    {
        $fields = $this->validated();
        foreach (['service', 'pickup_location', 'pickup_times', 'delivery_to', 'delivery_times', 'notes'] as $key) {
            if (array_key_exists($key, $fields)) {
                $fields[$key] = trim(is_string($fields[$key]) ? $fields[$key] : '');
            }
        }
        // Only means something when an existing order is cancelled.
        if ($this->isMethod('POST')) {
            unset($fields['carrier_called']);
        }

        return $fields;
    }
}
