<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrders;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A receipt on an order: per line the received quantity and `seen`, the received quantity the screen knew.
 */
final class ReceiveRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:'.PurchaseOrders::MAX_LINES],
            'lines.*' => ['array:line_id,quantity,seen'],
            'lines.*.line_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'regex:'.OrderRequest::QUANTITY, 'not_regex:/^0+(\.0+)?$/'],
            'lines.*.seen' => ['required', 'regex:/^\d{1,9}(\.\d{1,4})?$/'],
            'allow_over' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return list<array{line_id: string, quantity: string, seen: string}>
     */
    public function entries(): array
    {
        $entries = [];
        foreach ((array) $this->input('lines', []) as $line) {
            $line = is_array($line) ? $line : [];
            $entries[] = ['line_id' => (string) ($line['line_id'] ?? ''), 'quantity' => (string) ($line['quantity'] ?? '0'), 'seen' => (string) ($line['seen'] ?? '0')];
        }

        return $entries;
    }
}
