<?php

namespace App\Domains\Invoices;

use App\Domains\Klanten\CustomerDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Makes and changes invoices: the "invoice from lines" service of ADR 0050. Every source (the screen, a paid webshop
 * order, later quotes and work orders) hands a draft with lines to create(); the totals are always computed here
 * (InvoiceMath), never taken from the caller. Finalising, crediting and payment live in InvoiceLifecycle.
 *
 * @phpstan-type DraftLine array{article_id?: string|null, code?: string|null, description: string, quantity_hundredths: int, unit?: string|null, unit_price_cents: int, vat_rate: int, revenue_group?: string, is_deposit?: bool}
 * @phpstan-type DraftCustomer array{name?: string|null, contact?: string|null, address?: string|null, email?: string|null, phone?: string|null, vat_number?: string|null}
 * @phpstan-type Draft array{customer_id?: string|null, invoice_date?: string|null, due_date?: string|null, payment_days?: int|null, language?: string|null, reference?: string|null, customer?: DraftCustomer, intro?: string|null, notes?: string|null, prices_incl?: bool, vat_reverse_charge?: bool, discount_type?: string|null, discount_bp?: int|null, discount_cents?: int|null, discount_note?: string|null, settled_vat_number?: string|null, lines?: list<DraftLine>}
 * `settled_vat_number` comes only from a document that settled "btw verlegd" before (the credited invoice, the order): the VAT
 * number on it counts, whatever the customer card says today.
 * @phpstan-type Links array{source?: string, kind?: string, credit_of_id?: string|null, debtor_id?: string|null, web_order_id?: string|null, web_order_shipment_id?: string|null, web_order_change_id?: string|null, web_return_id?: string|null, quote_id?: string|null, work_order_id?: string|null, deposit?: array{quote_number: string, amount_cents: int, instalment_id?: string}|null}
 */
final class InvoiceBook
{
    public const int MAX_LINES = 400;

    public const array CUSTOMER_FIELDS = ['name' => 200, 'contact' => 200, 'address' => 400, 'email' => 200, 'phone' => 40, 'vat_number' => 30];

    public function __construct(
        private readonly InvoiceSettings $settings,
        private readonly CustomerDirectory $customers,
    ) {}

    /**
     * Creates a draft invoice from lines.
     *
     * @param  Draft  $draft
     * @param  Links  $links
     *
     * @throws InvoiceRefused
     */
    public function create(array $draft, array $links = [], ?string $userId = null): Invoice
    {
        return DB::transaction(function () use ($draft, $links, $userId): Invoice {
            $invoice = new Invoice;
            $invoice->forceFill([
                'kind' => ($links['kind'] ?? Invoice::INVOICE) === Invoice::CREDIT ? Invoice::CREDIT : Invoice::INVOICE,
                'source' => in_array($links['source'] ?? 'handmatig', Invoice::SOURCES, true) ? ($links['source'] ?? 'handmatig') : 'handmatig',
                'credit_of_id' => $links['credit_of_id'] ?? null,
                'debtor_id' => $links['debtor_id'] ?? null,
                'web_order_id' => $links['web_order_id'] ?? null,
                'web_order_shipment_id' => $links['web_order_shipment_id'] ?? null,
                'web_order_change_id' => $links['web_order_change_id'] ?? null,
                'web_return_id' => $links['web_return_id'] ?? null,
                'quote_id' => $links['quote_id'] ?? null,
                'work_order_id' => $links['work_order_id'] ?? null,
                'deposit' => $links['deposit'] ?? null,
                'created_by' => $userId,
            ]);
            $this->fill($invoice, $draft);
            $invoice->save();
            $this->writeLines($invoice, $draft['lines'] ?? []);

            return $this->fresh($invoice->id);
        });
    }

    /**
     * Replaces the content of a draft. A line stays a deposit settlement only when the draft already had one (one flag per
     * existing line): a new one is made from the quote or the order. With the version of what the screen loaded, content
     * that changed since is never overwritten: Meerwerk that was added meanwhile would be lost and never billed.
     *
     * @param  Draft  $draft
     *
     * @throws InvoiceRefused
     */
    public function update(Invoice $invoice, array $draft, ?string $version = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $draft, $version): Invoice {
            $locked = Invoice::query()->select(Invoice::COLUMNS)->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isDraft()) {
                throw InvoiceRefused::text('not_draft', reason: 'locked');
            }
            if ($version !== null && $version !== self::version($locked)) {
                throw InvoiceRefused::text('changed_elsewhere');
            }
            $deposits = InvoiceLine::query()->where('invoice_id', $locked->id)->where('is_deposit', true)->count();
            $lines = [];
            foreach ($draft['lines'] ?? [] as $line) {
                $line['is_deposit'] = ($line['is_deposit'] ?? false) && $deposits-- > 0;
                $lines[] = $line;
            }
            $draft['lines'] = $lines;
            // Made from an invoice or an order: that settled the customer and the VAT, not the customer card of today.
            $sameVat = $locked->vat_reverse_charge || ! ($draft['vat_reverse_charge'] ?? false);
            if (($locked->isCredit() || $locked->web_order_id !== null) && $sameVat && ($draft['customer_id'] ?? null) === $locked->customer_id) {
                $draft['settled_vat_number'] = (string) ($locked->customer['vat_number'] ?? '');
            }
            $this->fill($locked, $draft);
            $locked->save();
            InvoiceLine::query()->where('invoice_id', $locked->id)->delete();
            $this->writeLines($locked, $lines);

            return $this->fresh($locked->id);
        });
    }

    /** A fingerprint of what the screen edits of an invoice: it changes when somebody changes the content. */
    public static function version(Invoice $invoice): string
    {
        $content = $invoice->only(['customer_id', 'payment_days', 'language', 'reference', 'customer', 'intro', 'notes', 'prices_incl', 'vat_reverse_charge', 'discount_type', 'discount_bp', 'discount_cents', 'discount_note']);
        $lines = $invoice->lines->map(static fn (InvoiceLine $line): array => $line->only(['article_id', 'code', 'description', 'quantity_hundredths', 'unit', 'unit_price_cents', 'vat_rate', 'revenue_group', 'is_deposit']))->values()->all();

        return hash_hmac('sha256', 'invoice-version:'.json_encode([$content, $invoice->invoice_date->toDateString(), $invoice->due_date->toDateString(), $lines]), config()->string('app.key'));
    }

    /**
     * Adds lines at the end of a draft; what the office changed on it stays.
     *
     * @param  list<DraftLine>  $lines  in the price mode of the invoice
     *
     * @throws InvoiceRefused
     */
    public function addLines(Invoice $invoice, array $lines): Invoice
    {
        return DB::transaction(function () use ($invoice, $lines): Invoice {
            $locked = Invoice::query()->select(Invoice::COLUMNS)->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $current = [];
            foreach (InvoiceLine::query()->select(InvoiceLine::COLUMNS)->where('invoice_id', $locked->id)->orderBy('position')->get() as $line) {
                $current[] = [
                    'article_id' => $line->article_id, 'code' => $line->code, 'description' => $line->description, 'quantity_hundredths' => $line->quantity_hundredths, 'unit' => $line->unit,
                    'unit_price_cents' => $line->unit_price_cents, 'vat_rate' => $line->vat_rate, 'revenue_group' => $line->revenue_group, 'is_deposit' => $line->is_deposit,
                ];
            }

            return $this->update($locked, [
                'customer_id' => $locked->customer_id, 'customer' => $locked->customer, 'invoice_date' => $locked->invoice_date->toDateString(), 'due_date' => $locked->due_date->toDateString(),
                'payment_days' => $locked->payment_days, 'language' => $locked->language, 'reference' => $locked->reference, 'intro' => $locked->intro, 'notes' => $locked->notes,
                'prices_incl' => $locked->prices_incl, 'vat_reverse_charge' => $locked->vat_reverse_charge, 'discount_type' => $locked->discount_type, 'discount_bp' => $locked->discount_bp,
                'discount_cents' => $locked->discount_cents, 'discount_note' => $locked->discount_note, 'lines' => [...$current, ...$lines],
            ]);
        });
    }

    /**
     * Deletes a draft; a final invoice stays (bewaarplicht).
     *
     * @throws InvoiceRefused
     */
    public function delete(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $locked = Invoice::query()->select(['id', 'status'])->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isDraft()) {
                throw InvoiceRefused::text('final_delete');
            }
            $locked->delete();
        });
    }

    /**
     * The totals of a draft without saving it (the screen shows them while typing; ADR 0016: the SPA computes nothing).
     *
     * @param  Draft  $draft
     * @return array<string, mixed>
     */
    public function preview(array $draft): array
    {
        $invoice = new Invoice;
        $this->fill($invoice, $draft);

        return [
            'invoice_date' => $invoice->invoice_date->toDateString(),
            'due_date' => $invoice->due_date->toDateString(),
            'subtotal_cents' => $invoice->subtotal_cents,
            'discount_total_cents' => $invoice->discount_total_cents,
            'excl_cents' => $invoice->excl_cents,
            'vat_cents' => $invoice->vat_cents,
            'total_cents' => $invoice->total_cents,
            'vat' => $invoice->vat_breakdown['vat'] ?? [],
            'lines' => array_map(fn (array $line): int => InvoiceMath::lineAmount($line['quantity_hundredths'], $line['unit_price_cents']), $draft['lines'] ?? []),
        ];
    }

    public function fresh(string $id): Invoice
    {
        return Invoice::query()->select(Invoice::COLUMNS)->with('lines')->whereKey($id)->firstOrFail();
    }

    /**
     * Fills the fields of an invoice from a draft and computes its totals.
     *
     * @param  Draft  $draft
     *
     * @throws InvoiceRefused
     */
    private function fill(Invoice $invoice, array $draft): void
    {
        $settings = $this->settings->get();
        $customerId = $draft['customer_id'] ?? null;
        $settled = $draft['settled_vat_number'] ?? null;
        $profile = null;
        if ($customerId !== null) {
            $profile = $this->customers->invoiceProfile($customerId);
            if ($profile === null && $settled === null) {
                throw InvoiceRefused::text('unknown_customer', status: 422, field: 'customer_id');
            }
        }

        $customer = [];
        foreach (self::CUSTOMER_FIELDS as $field => $length) {
            $value = trim(mb_substr((string) ($draft['customer'][$field] ?? ''), 0, $length));
            $customer[$field] = $value === '' ? null : $value;
        }
        $reverse = (bool) ($draft['vat_reverse_charge'] ?? false);
        if ($reverse && $settled !== null && $settled !== '') {
            $customer['vat_number'] = mb_substr($settled, 0, self::CUSTOMER_FIELDS['vat_number']);
        } elseif ($reverse) {
            if ($profile === null || ! CustomerDirectory::foreignVatApproved($profile['vat_number'], $profile['vat_status'])) {
                throw InvoiceRefused::text('reverse_needs_customer', status: 422, field: 'vat_reverse_charge');
            }
            // The VAT number on the invoice is always the checked one of the customer, never typed.
            $customer['vat_number'] = $profile['vat_number'];
        }

        $date = self::date($draft['invoice_date'] ?? null) ?? CarbonImmutable::now('Europe/Amsterdam')->startOfDay();
        $paymentDays = $draft['payment_days'] ?? $profile['payment_days'] ?? null;
        $paymentDays = $paymentDays === null ? null : max(0, min(365, $paymentDays));
        $due = self::date($draft['due_date'] ?? null);
        if ($due === null || $due->lessThan($date)) {
            $due = $date->addDays($paymentDays ?? $settings['payment_days']);
        }
        $discountType = ($draft['discount_type'] ?? 'pct') === 'amount' ? 'amount' : 'pct';
        $language = $draft['language'] ?? $profile['language'] ?? 'nl';

        $lines = $draft['lines'] ?? [];
        $mathLines = array_map(static fn (array $line): array => [
            'quantity_hundredths' => $line['quantity_hundredths'],
            'unit_price_cents' => $line['unit_price_cents'],
            'vat_rate' => $reverse ? 0 : $line['vat_rate'],
            'revenue_group' => $line['revenue_group'] ?? 'producten',
            'is_deposit' => $line['is_deposit'] ?? false,
        ], $lines);
        $pricesIncl = (bool) ($draft['prices_incl'] ?? false);
        $discountBp = $discountType === 'pct' ? max(0, min(10000, $draft['discount_bp'] ?? 0)) : 0;
        $discountCents = $discountType === 'amount' ? max(0, $draft['discount_cents'] ?? 0) : 0;
        $totals = InvoiceMath::totals($mathLines, $pricesIncl, $discountType, $discountBp, $discountCents, $reverse);

        $invoice->forceFill([
            'customer_id' => $customerId,
            'invoice_date' => $date,
            'due_date' => $due,
            'payment_days' => $paymentDays,
            'language' => $language === 'en' ? 'en' : 'nl',
            'reference' => self::nullable($draft['reference'] ?? null, 120),
            'customer' => $customer,
            'customer_name' => $customer['name'] ?? '',
            'intro' => self::nullable($draft['intro'] ?? null, 2000),
            'notes' => self::nullable($draft['notes'] ?? null, 2000),
            'prices_incl' => $pricesIncl,
            'vat_reverse_charge' => $reverse,
            'discount_type' => $discountType,
            'discount_bp' => $discountBp,
            'discount_cents' => $discountCents,
            'discount_note' => self::nullable($draft['discount_note'] ?? null, 120),
            'subtotal_cents' => $totals['subtotal_cents'],
            'discount_total_cents' => $totals['discount_total_cents'],
            'excl_cents' => $totals['excl_cents'],
            'vat_cents' => $totals['vat_cents'],
            'total_cents' => $totals['total_cents'],
            'vat_breakdown' => ['vat' => $totals['vat'], 'categories' => $totals['categories']],
        ]);
    }

    /**
     * @param  list<DraftLine>  $lines
     */
    private function writeLines(Invoice $invoice, array $lines): void
    {
        foreach (array_slice($lines, 0, self::MAX_LINES) as $position => $line) {
            $row = new InvoiceLine;
            $row->forceFill([
                'invoice_id' => $invoice->id,
                'position' => $position + 1,
                'article_id' => $line['article_id'] ?? null,
                'code' => self::nullable($line['code'] ?? null, 40),
                'description' => mb_substr(trim($line['description']), 0, 500),
                'quantity_hundredths' => $line['quantity_hundredths'],
                'unit' => self::nullable($line['unit'] ?? null, 12),
                'unit_price_cents' => $line['unit_price_cents'],
                'amount_cents' => InvoiceMath::lineAmount($line['quantity_hundredths'], $line['unit_price_cents']),
                // The real rate, also with reverse charge: it counts again when the choice is switched off (Melding: TAK-0435).
                'vat_rate' => $line['vat_rate'],
                'revenue_group' => array_key_exists($group = $line['revenue_group'] ?? 'producten', InvoiceMath::GROUPS) ? $group : 'producten',
                'is_deposit' => $line['is_deposit'] ?? false,
            ])->save();
        }
    }

    private static function date(?string $value): ?CarbonImmutable
    {
        if ($value === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Europe/Amsterdam');

        return $date instanceof CarbonImmutable && $date->format('Y-m-d') === $value ? $date : null;
    }

    private static function nullable(?string $value, int $length): ?string
    {
        $text = trim(mb_substr((string) $value, 0, $length));

        return $text === '' ? null : $text;
    }
}
