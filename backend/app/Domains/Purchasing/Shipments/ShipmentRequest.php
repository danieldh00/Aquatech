<?php

namespace App\Domains\Purchasing\Shipments;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Input of a shipment; every field is optional on an update. The right on `inkoop` is checked by the route.
 */
final class ShipmentRequest extends FormRequest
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
        $date = ['sometimes', 'nullable', 'date_format:Y-m-d'];
        $days = ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'];
        $short = static fn (int $max): array => ['sometimes', 'nullable', 'string', 'max:'.$max];

        return [
            'status' => ['sometimes', Rule::in(Shipment::STATUSES)],
            'transport_type' => ['sometimes', Rule::in(Shipment::TRANSPORT_TYPES)],
            'container_number' => $short(20),
            'bill_of_lading' => $short(40),
            'shipping_line' => $short(80),
            'vessel' => $short(80),
            'vessel_imo' => $short(10),
            'load_port' => $short(80),
            'discharge_port' => $short(80),
            'tracking_url' => ['sometimes', 'nullable', 'string', 'max:400', 'url:https'],
            'product_type' => $short(200),
            'expected_weight_kg' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
            'production_start_on' => $date,
            'production_days' => $days,
            'ready_on' => $date,
            'departure_on' => $date,
            'transit_days' => $days,
            'eta_on' => $date,
            'arrival_on' => $date,
            'handling_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'free_time_days' => $days,
            'notes' => $short(4000),
            'order_ids' => ['sometimes', 'array', 'max:50'],
            'order_ids.*' => ['uuid'],
        ];
    }

    /**
     * The shipment fields without the order list; an empty text becomes '' (the columns are not nullable).
     *
     * @return array<string, mixed>
     */
    public function fields(): array
    {
        $fields = collect($this->validated())->except('order_ids')->all();
        foreach (['container_number', 'bill_of_lading', 'shipping_line', 'vessel', 'vessel_imo', 'load_port', 'discharge_port', 'tracking_url', 'product_type', 'notes'] as $key) {
            if (array_key_exists($key, $fields)) {
                $fields[$key] = trim(is_string($fields[$key]) ? $fields[$key] : '');
            }
        }

        return $fields;
    }
}
