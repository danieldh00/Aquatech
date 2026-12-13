<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrders;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A new or changed purchase order with its lines (the list replaces the old one). Quantities in the base unit with at
 * most four decimals, prices in whole cents excluding VAT; an empty price is taken from the supplier link or the article.
 */
final class OrderRequest extends FormRequest
{
    /** A quantity above zero with at most four decimals. */
    public const string QUANTITY = '/^\d{1,9}(\.\d{1,4})?$/';

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'uuid'],
            'expected_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'supplier_reference' => ['nullable', 'string', 'max:60'],
            'lines' => ['present', 'array', 'max:'.PurchaseOrders::MAX_LINES],
            'lines.*' => ['array:article_id,quantity,unit_cost_cents,supplier_sku,pack_name,pack_qty'],
            'lines.*.article_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'regex:'.self::QUANTITY, 'not_regex:/^0+(\.0+)?$/'],
            'lines.*.unit_cost_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'lines.*.supplier_sku' => ['nullable', 'string', 'max:60'],
            // A purchase pack of the supplier (Melding: TAK-0030): quantity and price stay per piece.
            'lines.*.pack_name' => ['nullable', 'string', 'max:40'],
            'lines.*.pack_qty' => ['nullable', 'integer', 'min:2', 'max:1000000', 'required_with:lines.*.pack_name'],
            // Only for goods received at once (ADR 0120): freight on the slip, spread over the received articles.
            'freight_cents' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'freight_note' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array{supplier_id: string, expected_on: string|null, notes: string, supplier_reference: string, lines: list<array{article_id: string, quantity: string, unit_cost_cents: int|null, supplier_sku: string, pack_name: string, pack_qty: int|null}>}
     */
    public function order(): array
    {
        $lines = [];
        foreach ((array) $this->input('lines', []) as $line) {
            $line = is_array($line) ? $line : [];
            $cost = $line['unit_cost_cents'] ?? null;
            $packName = trim(self::text($line['pack_name'] ?? ''));
            $packQty = $line['pack_qty'] ?? null;
            $lines[] = [
                'article_id' => self::text($line['article_id'] ?? ''),
                'quantity' => self::text($line['quantity'] ?? '0'),
                'unit_cost_cents' => is_numeric($cost) ? (int) $cost : null,
                'supplier_sku' => trim(self::text($line['supplier_sku'] ?? '')),
                'pack_name' => $packName,
                'pack_qty' => $packName !== '' && is_numeric($packQty) ? (int) $packQty : null,
            ];
        }
        $expected = $this->string('expected_on')->toString();

        return [
            'supplier_id' => $this->string('supplier_id')->toString(),
            'expected_on' => $expected === '' ? null : $expected,
            'notes' => $this->string('notes')->trim()->toString(),
            'supplier_reference' => $this->string('supplier_reference')->trim()->toString(),
            'lines' => $lines,
        ];
    }

    /**
     * Freight on the slip of goods received at once (cents excluding VAT, 0 = none) and its note.
     *
     * @return array{cents: int, note: string}
     */
    public function freight(): array
    {
        return ['cents' => $this->integer('freight_cents'), 'note' => $this->string('freight_note')->trim()->toString()];
    }

    /** A validated scalar as text; anything else is empty. */
    public static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
