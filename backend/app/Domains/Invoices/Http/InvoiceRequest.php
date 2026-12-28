<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\InvoiceMath;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The content of a draft invoice: customer, dates, texts, discount and lines. Quantity as decimal text with at most two
 * decimals ("1.25"), prices in cents. The totals are never part of the input (ADR 0016).
 *
 * @phpstan-import-type Draft from InvoiceBook
 * @phpstan-import-type DraftLine from InvoiceBook
 */
class InvoiceRequest extends FormRequest
{
    public const string QUANTITY = '/^-?\d{1,7}([.,]\d{1,2})?$/';

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            // The version of the draft the screen loaded (InvoiceBook::version).
            'version' => ['nullable', 'string', 'max:64'],
            'customer_id' => ['nullable', 'uuid'],
            'invoice_date' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'payment_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'language' => ['nullable', Rule::in(['nl', 'en'])],
            'reference' => ['nullable', 'string', 'max:120'],
            'customer' => ['nullable', 'array:name,contact,address,email,phone,vat_number'],
            'customer.name' => ['nullable', 'string', 'max:200'],
            'customer.contact' => ['nullable', 'string', 'max:200'],
            'customer.address' => ['nullable', 'string', 'max:400'],
            'customer.email' => ['nullable', 'email:rfc', 'max:200'],
            'customer.phone' => ['nullable', 'string', 'max:40'],
            'customer.vat_number' => ['nullable', 'string', 'max:30'],
            'intro' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'prices_incl' => ['nullable', 'boolean'],
            'vat_reverse_charge' => ['nullable', 'boolean'],
            'discount_type' => ['nullable', Rule::in(['pct', 'amount'])],
            'discount_bp' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'discount_cents' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'discount_note' => ['nullable', 'string', 'max:120'],
            'lines' => ['present', 'array', 'max:'.InvoiceBook::MAX_LINES],
            'lines.*' => ['array:article_id,code,description,quantity,unit,unit_price_cents,vat_rate,revenue_group,is_deposit'],
            'lines.*.article_id' => ['nullable', 'uuid'],
            'lines.*.code' => ['nullable', 'string', 'max:40'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.quantity' => ['required', 'regex:'.self::QUANTITY],
            'lines.*.unit' => ['nullable', 'string', 'max:12'],
            'lines.*.unit_price_cents' => ['required', 'integer', 'min:-1000000000', 'max:1000000000'],
            'lines.*.vat_rate' => ['required', 'integer', Rule::in(InvoiceMath::VAT_RATES)],
            'lines.*.revenue_group' => ['nullable', Rule::in(array_keys(InvoiceMath::GROUPS))],
            // Only kept for a line that already settles a deposit (InvoiceBook::update).
            'lines.*.is_deposit' => ['nullable', 'boolean'],
        ];
    }

    /**
     * The names of the lines in an error message ("omschrijving is verplicht").
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'lines' => 'regels', 'lines.*.code' => 'artikelcode', 'lines.*.description' => 'omschrijving', 'lines.*.quantity' => 'aantal',
            'lines.*.unit' => 'eenheid', 'lines.*.unit_price_cents' => 'prijs', 'lines.*.vat_rate' => 'btw-tarief', 'lines.*.revenue_group' => 'omzetgroep',
        ];
    }

    public function version(): ?string
    {
        return self::text($this->validated('version'));
    }

    /**
     * The validated input as a draft for InvoiceBook.
     *
     * @return Draft
     */
    public function draft(): array
    {
        /** @var array<string, mixed> $input */
        $input = $this->validated();
        $lines = [];
        foreach (is_array($input['lines'] ?? null) ? $input['lines'] : [] as $line) {
            if (! is_array($line)) {
                continue;
            }
            $lines[] = [
                'article_id' => self::text($line['article_id'] ?? null),
                'code' => self::text($line['code'] ?? null),
                'description' => (string) self::text($line['description'] ?? null),
                'quantity_hundredths' => self::hundredths((string) self::text($line['quantity'] ?? '0')),
                'unit' => self::text($line['unit'] ?? null),
                'unit_price_cents' => is_int($line['unit_price_cents'] ?? null) ? $line['unit_price_cents'] : 0,
                'vat_rate' => is_int($line['vat_rate'] ?? null) ? $line['vat_rate'] : 21,
                'revenue_group' => self::text($line['revenue_group'] ?? null) ?? 'producten',
                'is_deposit' => (bool) ($line['is_deposit'] ?? false),
            ];
        }
        $customer = [];
        foreach (array_keys(InvoiceBook::CUSTOMER_FIELDS) as $field) {
            $customer[$field] = self::text(is_array($input['customer'] ?? null) ? ($input['customer'][$field] ?? null) : null);
        }

        return [
            'customer_id' => self::text($input['customer_id'] ?? null),
            'invoice_date' => self::text($input['invoice_date'] ?? null),
            'due_date' => self::text($input['due_date'] ?? null),
            'payment_days' => is_int($input['payment_days'] ?? null) ? $input['payment_days'] : null,
            'language' => self::text($input['language'] ?? null),
            'reference' => self::text($input['reference'] ?? null),
            'customer' => $customer,
            'intro' => self::text($input['intro'] ?? null),
            'notes' => self::text($input['notes'] ?? null),
            'prices_incl' => (bool) ($input['prices_incl'] ?? false),
            'vat_reverse_charge' => (bool) ($input['vat_reverse_charge'] ?? false),
            'discount_type' => self::text($input['discount_type'] ?? null),
            'discount_bp' => is_int($input['discount_bp'] ?? null) ? $input['discount_bp'] : 0,
            'discount_cents' => is_int($input['discount_cents'] ?? null) ? $input['discount_cents'] : 0,
            'discount_note' => self::text($input['discount_note'] ?? null),
            'lines' => $lines,
        ];
    }

    /** "1,25" or "1.25" to 125. */
    public static function hundredths(string $quantity): int
    {
        $text = str_replace(',', '.', trim($quantity));
        $negative = str_starts_with($text, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($text, '-'), 2), 2, '');
        $value = (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');

        return $negative ? -$value : $value;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
