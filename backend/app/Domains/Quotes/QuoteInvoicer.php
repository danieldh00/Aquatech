<?php

namespace App\Domains\Quotes;

use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\InvoiceLifecycle;
use App\Domains\Invoices\InvoiceRefused;
use App\Domains\Invoices\InvoiceSender;
use App\Domains\Invoices\QuoteInvoices;
use App\Domains\Settings\Modules;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Invoices from an accepted quote (ADR 0070), through the invoice service of ADR 0050 (InvoiceBook::create with
 * `links`): the deposit invoice (the deposit incl. VAT spread over the VAT rates of the quote) and the final invoice
 * (the counting lines of the quote, minus every deposit invoice that is not credited, per VAT rate).
 *
 * @phpstan-import-type Draft from InvoiceBook
 * @phpstan-import-type Links from InvoiceBook
 * @phpstan-import-type QuoteInvoice from QuoteInvoices
 */
final class QuoteInvoicer
{
    public function __construct(
        private readonly QuoteBook $book,
        private readonly InvoiceBook $invoices,
        private readonly QuoteInvoices $quoteInvoices,
        private readonly InvoiceLifecycle $lifecycle,
        private readonly InvoiceSender $sender,
        private readonly QuoteSettings $settings,
        private readonly Modules $modules,
    ) {}

    /**
     * The final invoice as a draft.
     *
     * @throws QuoteRefused|InvoiceRefused
     */
    public function invoice(Quote $quote, ?string $userId): string
    {
        return DB::transaction(function () use ($quote, $userId): string {
            $locked = $this->book->lock($quote->id);
            if ($locked->status !== Quote::ACCEPTED) {
                throw QuoteRefused::text('not_accepted');
            }
            $existing = $this->quoteInvoices->forQuote($locked->id);
            self::refuseSecondFinal($existing);
            $final = $this->finalDraft($this->book->fresh($locked->id), $existing);

            return $this->invoices->create($final['draft'], $final['links'], $userId)->id;
        });
    }

    /**
     * The final invoice of a quote as a draft with its links, without making it: for the work order that invoices the
     * quote with the extra material (WorkOrders\QuoteSource). Null when the quote does not exist here. A quote that
     * already has a final invoice (made on the quote or on another work order) is refused, so it is never billed twice.
     *
     * @return array{draft: Draft, links: Links}|null
     *
     * @throws QuoteRefused
     */
    public function finalInvoiceDraft(string $quoteId): ?array
    {
        if (preg_match('/^[0-9a-fA-F-]{36}$/', $quoteId) !== 1) {
            return null;
        }
        if (! Quote::query()->whereKey($quoteId)->whereNull('deleted_at')->exists()) {
            return null;
        }
        // Same row lock as invoice(): an invoice on the quote and one on its work order at the same moment wait for each other.
        $quote = DB::transaction(fn (): Quote => $this->book->lock($quoteId));
        $existing = $this->quoteInvoices->forQuote($quote->id);
        self::refuseSecondFinal($existing);

        return $this->finalDraft($this->book->fresh($quote->id), $existing);
    }

    /**
     * Refuses when the quote already has a final invoice (any status) that is not credited.
     *
     * @param  list<QuoteInvoice>  $existing
     *
     * @throws QuoteRefused
     */
    private static function refuseSecondFinal(array $existing): void
    {
        foreach ($existing as $invoice) {
            if ($invoice['kind'] === 'factuur' && ! $invoice['deposit'] && ! $invoice['credited']) {
                throw QuoteRefused::text('already_invoiced');
            }
        }
    }

    /**
     * The counting lines of the quote, minus every final deposit invoice that is not credited (per VAT rate).
     *
     * @param  list<QuoteInvoice>  $existing
     * @return array{draft: Draft, links: Links}
     */
    private function finalDraft(Quote $full, array $existing): array
    {
        $english = $full->language === 'en';
        $lines = [];
        foreach ($full->lines as $line) {
            if (! $line->counts()) {
                continue;
            }
            $lines[] = [
                'article_id' => $line->article_id, 'code' => $line->code, 'description' => $line->description,
                'quantity_hundredths' => $line->quantity_hundredths, 'unit' => $line->unit, 'unit_price_cents' => $line->netUnitPriceCents(),
                'vat_rate' => $line->vat_rate, 'revenue_group' => QuoteMath::GROUP_OF[$line->section] ?? 'overig',
            ];
        }
        foreach ($existing as $invoice) {
            if (! $invoice['deposit'] || $invoice['credited'] || $invoice['kind'] !== 'factuur' || $invoice['status'] === 'concept') {
                continue;
            }
            foreach ($invoice['lines'] as $depositLine) {
                $lines[] = [
                    'description' => QuoteText::get($english ? 'deposit_minus_en' : 'deposit_minus', ['number' => $full->number, 'rate' => $depositLine['vat_rate']]),
                    'quantity_hundredths' => 100, 'unit_price_cents' => -$depositLine['amount_cents'], 'vat_rate' => $depositLine['vat_rate'],
                    // Revenue group overig, as in the old app (invoice-core fromWorkOrder): the ledger account of the deposit.
                    'revenue_group' => 'overig', 'is_deposit' => true,
                ];
            }
        }

        return ['draft' => [
            ...$this->head($full),
            'discount_type' => $full->discount_type, 'discount_bp' => $full->discount_bp, 'discount_cents' => $full->discount_cents,
            'discount_note' => $full->discount_note, 'lines' => $lines,
        ], 'links' => ['source' => 'offerte', 'quote_id' => $full->id]];
    }

    /**
     * The deposit invoice as a draft.
     *
     * @throws QuoteRefused|InvoiceRefused
     */
    public function depositInvoice(Quote $quote, ?string $userId): string
    {
        return DB::transaction(function () use ($quote, $userId): string {
            $locked = $this->book->lock($quote->id);
            if ($locked->status !== Quote::ACCEPTED) {
                throw QuoteRefused::text('not_accepted');
            }
            $amount = QuoteBook::depositAmount($locked);
            if ($amount <= 0) {
                throw QuoteRefused::text('no_deposit');
            }
            foreach ($this->quoteInvoices->forQuote($locked->id) as $invoice) {
                if ($invoice['kind'] === 'factuur' && ! $invoice['credited']) {
                    throw QuoteRefused::text($invoice['deposit'] ? 'deposit_exists' : 'already_invoiced');
                }
            }
            $full = $this->book->fresh($locked->id);
            $english = $full->language === 'en';
            $lines = [];
            foreach (QuoteMath::depositSplit($amount, $full->vat_breakdown['vat'] ?? []) as $part) {
                $lines[] = [
                    'description' => QuoteText::get($english ? 'deposit_line_en' : 'deposit_line', ['number' => $full->number, 'rate' => $part['rate']]),
                    'quantity_hundredths' => 100, 'unit_price_cents' => $part['net_cents'], 'vat_rate' => $part['rate'], 'revenue_group' => 'overig',
                ];
            }

            return $this->invoices->create([...$this->head($full), 'lines' => $lines], [
                'source' => 'offerte', 'quote_id' => $full->id, 'deposit' => ['quote_number' => $full->number, 'amount_cents' => $amount],
            ], $userId)->id;
        });
    }

    /**
     * After an acceptance: the deposit invoice, made final and mailed to the customer (as in the old app). Only with the
     * setting on, the module part "Aanbetalingsfactuur automatisch versturen bij akkoord" on (it needs Facturen), a deposit on the quote and no invoice yet. Safe to run twice.
     */
    public function afterAccepted(string $quoteId, ?User $actor): void
    {
        if (! $this->settings->get()['deposit_invoice'] || ! $this->modules->isOn('aanbetaling-automatisch')) {
            return;
        }
        $quote = Quote::query()->select(Quote::COLUMNS)->whereKey($quoteId)->whereNull('deleted_at')->first();
        if ($quote === null || $quote->status !== Quote::ACCEPTED || QuoteBook::depositAmount($quote) <= 0) {
            return;
        }
        foreach ($this->quoteInvoices->forQuote($quote->id) as $invoice) {
            if ($invoice['kind'] === 'factuur' && ! $invoice['credited']) {
                return;
            }
        }
        $invoiceId = $this->depositInvoice($quote, $actor?->id);
        $invoice = $this->invoices->fresh($invoiceId);
        $final = $this->lifecycle->finalize($invoice, $actor);
        $to = (string) ($final->customer['email'] ?? '');
        if ($to !== '' && $this->sender->canSend()) {
            $this->sender->send($final, $to, null, null, $actor);
        }
    }

    /**
     * The invoice fields every invoice from this quote shares.
     *
     * @return array{customer_id: string|null, payment_days: int|null, language: string, reference: string, customer: array{name: string|null, contact: string|null, address: string|null, email: string|null, phone: string|null, vat_number: string|null}, vat_reverse_charge: bool}
     */
    private function head(Quote $quote): array
    {
        $customer = $quote->customer;

        return [
            'customer_id' => $quote->customer_id,
            'payment_days' => $quote->payment_days,
            'language' => $quote->language,
            'reference' => mb_substr(trim($quote->number.' '.$quote->title), 0, 120),
            'customer' => [
                'name' => $customer['name'] ?? null, 'contact' => $customer['contact'] ?? null, 'address' => $customer['address'] ?? null,
                'email' => $customer['email'] ?? null, 'phone' => $customer['phone'] ?? null, 'vat_number' => $customer['vat_number'] ?? null,
            ],
            'vat_reverse_charge' => $quote->vat_reverse_charge,
        ];
    }
}
