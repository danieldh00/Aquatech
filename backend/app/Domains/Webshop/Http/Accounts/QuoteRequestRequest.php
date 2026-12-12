<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Webshop\ShopPricer;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The cart a business customer asks a quote for (ADR 0094): article code (or CODE@PACK) and quantity per line.
 */
final class QuoteRequestRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:'.ShopPricer::MAX_LINES],
            'lines.*' => ['array:code,qty'],
            'lines.*.code' => ['required', 'string', 'max:60'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:'.ShopPricer::MAX_QTY],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['lines' => 'regels', 'lines.*.code' => 'artikelcode', 'lines.*.qty' => 'aantal'];
    }

    /**
     * @return list<array{code: string, qty: int}>
     */
    public function lines(): array
    {
        $lines = [];
        foreach ((array) $this->validated('lines', []) as $line) {
            if (is_array($line) && is_string($line['code'] ?? null) && is_numeric($line['qty'] ?? null)) {
                $lines[] = ['code' => $line['code'], 'qty' => (int) $line['qty']];
            }
        }

        return $lines;
    }
}
