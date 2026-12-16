<?php

namespace App\Domains\Webshop\ShippingClasses\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The lines of a quote or a manual order to calculate the shipping-class cost for (Melding: TAK-0080, ADR 0152):
 * the customer (empty = a private customer), the article lines (code and whole quantity; lines without a known
 * article are skipped), the goods subtotal after discounts excl. VAT, and the delivery postcode for the islands.
 */
final class CalculateShippingRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'uuid'],
            'lines' => ['present', 'array', 'max:300'],
            'lines.*' => ['array:code,qty'],
            'lines.*.code' => ['required', 'string', 'max:80'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'subtotal_excl_cents' => ['required', 'integer', 'min:-100000000000', 'max:100000000000'],
            'postcode' => ['nullable', 'string', 'max:10'],
        ];
    }

    public function customerId(): ?string
    {
        $id = $this->input('customer_id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * The article lines, the same code added up (the pricer prices one line per code).
     *
     * @return list<array{code: string, qty: int}>
     */
    public function lines(): array
    {
        /** @var list<array{code: string, qty: int|string}> $lines validated above */
        $lines = $this->validated('lines');
        $byCode = [];
        foreach ($lines as $line) {
            $code = trim($line['code']);
            if ($code === '') {
                continue;
            }
            $key = mb_strtoupper($code);
            $byCode[$key] = ['code' => $code, 'qty' => ($byCode[$key]['qty'] ?? 0) + (int) $line['qty']];
        }

        return array_values($byCode);
    }

    public function subtotalExclCents(): int
    {
        return max(0, $this->integer('subtotal_excl_cents'));
    }

    public function postcode(): ?string
    {
        $postcode = $this->input('postcode');

        return is_string($postcode) && trim($postcode) !== '' ? trim($postcode) : null;
    }
}
