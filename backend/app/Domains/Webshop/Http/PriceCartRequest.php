<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\ShopPricer;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A cart to price: optionally the customer it is for, the lines (article code or CODE@PACK, quantity) and, for the
 * shipping classes, the delivery country and postcode.
 */
final class PriceCartRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['sometimes', 'nullable', 'uuid'],
            'lines' => ['present', 'array', 'max:'.ShopPricer::MAX_LINES],
            'lines.*' => ['array:code,qty'],
            'lines.*.code' => ['required', 'string', 'max:60'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:'.ShopPricer::MAX_QTY],
            // Where it goes, for the shipping classes (Melding: TAK-0080): country code and postcode, both optional.
            'country' => ['sometimes', 'nullable', 'string', 'regex:/^[A-Z]{2}$/'],
            'postcode' => ['sometimes', 'nullable', 'string', 'max:10'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['customer_id' => 'klant', 'lines' => 'regels', 'lines.*.code' => 'artikelcode', 'lines.*.qty' => 'aantal'];
    }

    /** The delivery country, or null when not known yet. */
    public function country(): ?string
    {
        $country = $this->input('country');

        return is_string($country) ? $country : null;
    }

    /** The delivery postcode, or null when not known yet. */
    public function postcode(): ?string
    {
        $postcode = $this->input('postcode');

        return is_string($postcode) ? $postcode : null;
    }

    public function customerId(): ?string
    {
        $id = $this->input('customer_id');

        return is_string($id) ? $id : null;
    }

    /**
     * @return list<array{code: string, qty: int}>
     */
    public function lines(): array
    {
        $lines = [];
        foreach ((array) $this->input('lines', []) as $line) {
            if (is_array($line) && is_string($line['code'] ?? null) && is_numeric($line['qty'] ?? null)) {
                $lines[] = ['code' => $line['code'], 'qty' => (int) $line['qty']];
            }
        }

        return $lines;
    }
}
