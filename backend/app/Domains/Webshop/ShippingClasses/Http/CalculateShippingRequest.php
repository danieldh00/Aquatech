<?php

namespace App\Domains\Webshop\ShippingClasses\Http;

use App\Domains\Klanten\AddressParser;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The lines of a quote or a manual order to calculate the shipping-class cost for (Melding: TAK-0080, ADR 0152):
 * the customer (empty = a private customer), the article lines (code and whole quantity; lines without a known
 * article are skipped), the goods subtotal after discounts excl. VAT, and where it goes: country and postcode, or
 * the address text of a quote (read like the conversion to an order does). Classes apply only in the Netherlands.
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
            'country' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/'],
            // A quote has its address as text: country and postcode come from it, as when the quote becomes an order.
            'address' => ['nullable', 'string', 'max:1000'],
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

    /**
     * The delivery country and postcode: from the address text when one is given, otherwise the fields (no country =
     * the Netherlands).
     *
     * @return array{country: string|null, postcode: string|null}
     */
    public function destination(): array
    {
        $address = $this->input('address');
        if (is_string($address) && trim($address) !== '') {
            $parsed = AddressParser::parse($address, '', null);
            // The parser keeps only a two-letter code and reads anything else as NL; a written country name
            // (België, Germany) on the third line means abroad here.
            $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $address) ?: []), static fn (string $line): bool => $line !== ''));
            $third = mb_strtolower($lines[2] ?? '');
            $country = $third !== '' && preg_match('/^[a-z]{2}$/', $third) !== 1 && ! in_array($third, ['nederland', 'netherlands', 'the netherlands', 'holland'], true) ? 'XX' : $parsed['country'];

            return ['country' => $country, 'postcode' => $parsed['postcode'] !== '' ? $parsed['postcode'] : null];
        }
        $postcode = $this->input('postcode');
        $country = $this->input('country');

        return ['country' => is_string($country) ? $country : null, 'postcode' => is_string($postcode) && trim($postcode) !== '' ? trim($postcode) : null];
    }
}
