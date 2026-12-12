<?php

namespace App\Domains\Orderpick\Http;

use Illuminate\Foundation\Http\FormRequest;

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

    public function shipmentCount(): int
    {
        return $this->integer('shipment_count');
    }
}
