<?php

namespace App\Domains\Orderpick\Http;

use App\Domains\Purchasing\Shipments\Transport\Units\ShipmentUnits;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The GO! label of an order (TAK-0042): the picked pieces per order line, and when registering the colli as checked on
 * screen plus the confirmations for oversize colli and for an earlier booking that GO! never confirmed.
 */
final class GoLabelRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'lines' => ['sometimes', 'array', 'max:500'],
            'lines.*' => ['array:line_id,qty'],
            'lines.*.line_id' => ['required', 'uuid'],
            'lines.*.qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'confirm_oversize' => ['sometimes', 'boolean'],
            'confirm_pending' => ['sometimes', 'boolean'],
        ];
        if ($this->routeIs('orderpick.orders.go.register')) {
            $rules = [...$rules, ...ShipmentUnits::validation('units')];
        } else {
            $rules['lines'] = ['required', 'array', 'min:1', 'max:500'];
        }

        return $rules;
    }

    /**
     * The picked pieces per order line id.
     *
     * @return array<string, int>
     */
    public function quantities(): array
    {
        $quantities = [];
        foreach ((array) $this->validated('lines', []) as $line) {
            if (is_array($line) && is_string($line['line_id'] ?? null) && is_int($line['qty'] ?? null)) {
                $quantities[strtolower($line['line_id'])] = $line['qty'];
            }
        }

        return $quantities;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function units(): array
    {
        return ShipmentUnits::clean($this->input('units'));
    }
}
