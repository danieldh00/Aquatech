<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrders;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Confirmed prices of an invoice on a received order (Melding: TAK-0021): per line the purchase price per unit in
 * cents (excluding VAT and freight), and the invoice number.
 */
final class ApplyInvoiceRequest extends FormRequest
{
    /** Highest purchase price per unit in cents (one million euros), as on the order form. */
    public const int MAX_CENTS = 100000000;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:'.PurchaseOrders::MAX_LINES],
            'lines.*' => ['array:line_id,unit_cost_cents'],
            'lines.*.line_id' => ['required', 'uuid', 'distinct'],
            'lines.*.unit_cost_cents' => ['required', 'integer', 'min:0', 'max:'.self::MAX_CENTS],
            'document_number' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * @return list<array{line_id: string, unit_cost_cents: int}>
     */
    public function entries(): array
    {
        $entries = [];
        foreach ((array) $this->input('lines', []) as $line) {
            $line = is_array($line) ? $line : [];
            $cents = $line['unit_cost_cents'] ?? 0;
            $entries[] = ['line_id' => OrderRequest::text($line['line_id'] ?? ''), 'unit_cost_cents' => is_int($cents) || is_numeric($cents) ? (int) $cents : 0];
        }

        return $entries;
    }

    public function documentNumber(): string
    {
        return OrderRequest::text($this->input('document_number', ''));
    }
}
