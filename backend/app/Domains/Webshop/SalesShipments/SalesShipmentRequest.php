<?php

namespace App\Domains\Webshop\SalesShipments;

use App\Domains\Team\SensitiveData;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Input of a sales shipment (Melding: TAK-0034); every field is optional on an update. The right on `verkooporders` is checked by the route.
 */
final class SalesShipmentRequest extends FormRequest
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
        $time = ['sometimes', 'nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];
        $create = $this->isMethod('POST');

        $rules = [
            'web_order_id' => [$create ? 'required_without:quote_id' : 'prohibited', 'nullable', 'uuid'],
            'quote_id' => [$create ? 'required_without:web_order_id' : 'prohibited', 'nullable', 'uuid'],
            'transport_mode' => ['sometimes', Rule::in(SalesShipment::MODES)],
            'status' => ['sometimes', Rule::in(SalesShipment::STATUSES)],
            'pickup_address' => $short(1000),
            'delivery_address' => $short(1000),
            'contact_name' => $short(120),
            'contact_phone' => $short(40),
            'delivery_times' => $short(200),
            'unload_tail_lift' => ['sometimes', 'boolean'],
            'unload_crane' => ['sometimes', 'boolean'],
            'unload_forklift' => ['sometimes', 'boolean'],
            'size_weight' => $short(200),
            'planned_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'window_from' => $time,
            'window_to' => $time,
            'tracking_url' => ['sometimes', 'nullable', 'string', 'max:400', 'url:https'],
            'mail_planned' => ['sometimes', 'boolean'],
            'mail_underway' => ['sometimes', 'boolean'],
            'mail_rescheduled' => ['sometimes', 'boolean'],
            'mail_delivered' => ['sometimes', 'boolean'],
            'notes' => $short(4000),
        ];
        $user = $this->user();

        // What someone does not see (the phone number of the contact) is not written either, or saving would wipe it.
        return SensitiveData::except($rules, $user instanceof User ? $user : null, 'webshop.sales-shipments.update');
    }

    /**
     * The shipment fields without the owner ids; an empty text becomes '' (the columns are not nullable).
     *
     * @return array<string, mixed>
     */
    public function fields(): array
    {
        $fields = collect($this->validated())->except(['web_order_id', 'quote_id'])->all();
        foreach (['pickup_address', 'delivery_address', 'contact_name', 'contact_phone', 'delivery_times', 'size_weight', 'window_from', 'window_to', 'tracking_url', 'notes'] as $key) {
            if (array_key_exists($key, $fields)) {
                $fields[$key] = trim(is_string($fields[$key]) ? $fields[$key] : '');
            }
        }
        if (($fields['transport_mode'] ?? null) === 'eigen') {
            $fields['tracking_url'] = '';
        }

        return $fields;
    }
}
