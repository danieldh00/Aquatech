<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Invoices\Http\InvoiceRequest;
use App\Domains\Invoices\InvoiceMath;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The content of a quote as the editor sends it: customer, dates, texts, discount, deposit and lines. Quantity as
 * decimal text with at most two decimals, money in cents, percentages in basis points. Totals are never input
 * (ADR 0016).
 *
 * @phpstan-import-type Draft from QuoteBook
 */
class QuoteRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'uuid'],
            'title' => ['nullable', 'string', 'max:200'],
            'quote_date' => ['nullable', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:120'],
            'customer' => ['nullable', 'array:name,contact,address,email,phone,vat_number'],
            'customer.name' => ['nullable', 'string', 'max:200'],
            'customer.contact' => ['nullable', 'string', 'max:200'],
            'customer.address' => ['nullable', 'string', 'max:400'],
            'customer.email' => ['nullable', 'email:rfc', 'max:200'],
            'customer.phone' => ['nullable', 'string', 'max:40'],
            'customer.vat_number' => ['nullable', 'string', 'max:30'],
            'delivery_same' => ['nullable', 'boolean'],
            'delivery_address' => ['nullable', 'string', 'max:400'],
            'intro' => ['nullable', 'string', 'max:4000'],
            'terms' => ['nullable', 'string', 'max:6000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
            'discount_type' => ['nullable', Rule::in(['pct', 'amount'])],
            'discount_bp' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'discount_cents' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'discount_note' => ['nullable', 'string', 'max:120'],
            'payment_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'language' => ['nullable', Rule::in(['nl', 'en'])],
            'vat_reverse_charge' => ['nullable', 'boolean'],
            'layout' => ['nullable', Rule::in(['specificatie', 'totaal'])],
            'deposit' => ['nullable', 'array:on,type,bp,cents'],
            'deposit.on' => ['nullable', 'boolean'],
            'deposit.type' => ['nullable', Rule::in(['pct', 'amount'])],
            'deposit.bp' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'deposit.cents' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'plan_id' => ['nullable', 'uuid'],
            'plan_title' => ['nullable', 'string', 'max:200'],
            'lines' => ['present', 'array', 'max:'.QuoteBook::MAX_LINES],
            'lines.*' => ['array:key,article_id,code,description,quantity,unit,unit_price_cents,discount_type,discount_bp,discount_cents,vat_rate,section,optional,selected,note,note_checked'],
            'lines.*.key' => ['nullable', 'string', 'max:40'],
            'lines.*.article_id' => ['nullable', 'uuid'],
            'lines.*.code' => ['nullable', 'string', 'max:40'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.quantity' => ['required', 'regex:'.InvoiceRequest::QUANTITY],
            'lines.*.unit' => ['nullable', 'string', 'max:12'],
            'lines.*.unit_price_cents' => ['required', 'integer', 'min:-1000000000', 'max:1000000000'],
            'lines.*.discount_type' => ['nullable', Rule::in(['pct', 'amount'])],
            'lines.*.discount_bp' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'lines.*.discount_cents' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'lines.*.vat_rate' => ['required', 'integer', Rule::in(InvoiceMath::VAT_RATES)],
            'lines.*.section' => ['required', Rule::in(array_keys(Quote::SECTIONS))],
            'lines.*.optional' => ['nullable', 'boolean'],
            'lines.*.selected' => ['nullable', 'boolean'],
            'lines.*.note' => ['nullable', 'string', 'max:300'],
            'lines.*.note_checked' => ['nullable', 'boolean'],
        ];
    }

    /**
     * The validated input as a draft for QuoteBook.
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
                'key' => self::text($line['key'] ?? null),
                'article_id' => self::text($line['article_id'] ?? null),
                'code' => self::text($line['code'] ?? null),
                'description' => (string) self::text($line['description'] ?? null),
                'quantity_hundredths' => InvoiceRequest::hundredths((string) self::text($line['quantity'] ?? '0')),
                'unit' => self::text($line['unit'] ?? null),
                'unit_price_cents' => is_int($line['unit_price_cents'] ?? null) ? $line['unit_price_cents'] : 0,
                'discount_type' => self::text($line['discount_type'] ?? null),
                'discount_bp' => is_int($line['discount_bp'] ?? null) ? $line['discount_bp'] : 0,
                'discount_cents' => is_int($line['discount_cents'] ?? null) ? $line['discount_cents'] : 0,
                'vat_rate' => is_int($line['vat_rate'] ?? null) ? $line['vat_rate'] : 21,
                'section' => self::text($line['section'] ?? null) ?? 'materiaal',
                'optional' => (bool) ($line['optional'] ?? false),
                'selected' => (bool) ($line['selected'] ?? false),
                'note' => self::text($line['note'] ?? null),
                'note_checked' => (bool) ($line['note_checked'] ?? false),
            ];
        }
        $customer = [];
        foreach (array_keys(QuoteBook::CUSTOMER_FIELDS) as $field) {
            $customer[$field] = self::text(is_array($input['customer'] ?? null) ? ($input['customer'][$field] ?? null) : null);
        }
        $deposit = is_array($input['deposit'] ?? null) ? $input['deposit'] : [];
        $draft = [
            'customer_id' => self::text($input['customer_id'] ?? null),
            'title' => self::text($input['title'] ?? null),
            'quote_date' => self::text($input['quote_date'] ?? null),
            'valid_until' => self::text($input['valid_until'] ?? null),
            'reference' => self::text($input['reference'] ?? null),
            'customer' => $customer,
            'delivery_same' => ($input['delivery_same'] ?? true) !== false,
            'delivery_address' => self::text($input['delivery_address'] ?? null),
            'internal_note' => self::text($input['internal_note'] ?? null),
            'discount_type' => self::text($input['discount_type'] ?? null),
            'discount_bp' => is_int($input['discount_bp'] ?? null) ? $input['discount_bp'] : 0,
            'discount_cents' => is_int($input['discount_cents'] ?? null) ? $input['discount_cents'] : 0,
            'discount_note' => self::text($input['discount_note'] ?? null),
            'payment_days' => is_int($input['payment_days'] ?? null) ? $input['payment_days'] : null,
            'language' => self::text($input['language'] ?? null),
            'vat_reverse_charge' => (bool) ($input['vat_reverse_charge'] ?? false),
            'layout' => self::text($input['layout'] ?? null),
            'deposit_on' => (bool) ($deposit['on'] ?? false),
            'deposit_type' => self::text($deposit['type'] ?? null),
            'deposit_bp' => is_int($deposit['bp'] ?? null) ? $deposit['bp'] : null,
            'deposit_cents' => is_int($deposit['cents'] ?? null) ? $deposit['cents'] : null,
            'plan_id' => self::text($input['plan_id'] ?? null),
            'plan_title' => self::text($input['plan_title'] ?? null),
            'lines' => $lines,
        ];
        // Intro and terms only when sent: a new quote without them gets the default texts.
        foreach (['intro', 'terms'] as $field) {
            if ($this->has($field)) {
                $draft[$field] = self::text($input[$field] ?? null);
            }
        }

        return $draft;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
