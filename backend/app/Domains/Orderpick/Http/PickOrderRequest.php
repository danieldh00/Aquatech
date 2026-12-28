<?php

namespace App\Domains\Orderpick\Http;

use App\Domains\Orderpick\BackorderEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A pick: per order line the pieces in this shipment (0 or left out = stays on backorder) and the number of shipments
 * the picker knew, so a pick on a changed order is refused.
 */
final class PickOrderRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*' => ['array:line_id,qty'],
            'lines.*.line_id' => ['required', 'uuid'],
            'lines.*.qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'backorder' => ['nullable', 'array', 'max:500'],
            'backorder.*' => ['array:line_id,reason,actual_stock'],
            'backorder.*.line_id' => ['required', 'uuid'],
            'backorder.*.reason' => ['required', 'string', Rule::in(BackorderEntry::REASONS)],
            'backorder.*.actual_stock' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'client_id' => ['nullable', 'uuid'],
            'tracking_code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9._\\- ]*$/'],
            // The picker confirmed to ship an order that a colleague started.
            'take_over' => ['sometimes', 'boolean'],
            'shipment_count' => ['required', 'integer', 'min:0', 'max:1000'],
        ];
    }

    /**
     * @return list<array{line_id: string, qty: int}>
     */
    public function picked(): array
    {
        $lines = [];
        foreach ((array) $this->validated('lines') as $line) {
            if (is_array($line) && is_string($line['line_id'] ?? null) && is_int($line['qty'] ?? null)) {
                $lines[] = ['line_id' => strtolower($line['line_id']), 'qty' => $line['qty']];
            }
        }

        return $lines;
    }

    /**
     * The reason per line that stays on backorder, with the stock the picker counted when the stock was wrong.
     *
     * @return array<string, array{reason: string, actual_stock: int|null}>
     */
    public function reasons(): array
    {
        $reasons = [];
        foreach ((array) $this->validated('backorder', []) as $entry) {
            if (is_array($entry) && is_string($entry['line_id'] ?? null) && is_string($entry['reason'] ?? null)) {
                $actual = $entry['actual_stock'] ?? null;
                $reasons[strtolower($entry['line_id'])] = ['reason' => $entry['reason'], 'actual_stock' => is_int($actual) ? $actual : null];
            }
        }

        return $reasons;
    }

    /** The key of this pick from the device (queued picks), or null. */
    public function clientId(): ?string
    {
        $key = $this->validated('client_id');

        return is_string($key) ? strtolower($key) : null;
    }

    /** The tracking code typed with this shipment (a parcel that goes out outside the DPD label flow), or null. */
    public function trackingCode(): ?string
    {
        $code = trim($this->string('tracking_code')->toString());

        return $code === '' ? null : $code;
    }

    public function shipmentCount(): int
    {
        return $this->integer('shipment_count');
    }
}
