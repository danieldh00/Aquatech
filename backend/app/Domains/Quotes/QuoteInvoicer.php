<?php

namespace App\Domains\Quotes;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\InvoiceLifecycle;
use App\Domains\Invoices\InvoiceLine;
use App\Domains\Invoices\InvoiceRefused;
use App\Domains\Invoices\InvoiceSender;
use App\Domains\Invoices\QuoteDeposits;
use App\Domains\Invoices\QuoteInvoices;
use App\Domains\Quotes\Installation\PostContents;
use App\Domains\Quotes\Instalments\QuoteInstalment;
use App\Domains\Settings\Modules;
use App\Domains\Webshop\Orders\QuoteOrderPlacer;
use App\Domains\WorkOrders\WorkOrderExtras;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Invoices from an accepted quote (ADR 0070), through the invoice service of ADR 0050 (InvoiceBook::create with
 * `links`): the deposit invoice (the deposit incl. VAT spread over the VAT rates of the quote) and the final invoice
 * (the counting lines of the quote, minus the deposit that no other invoice deducted yet, per VAT rate). When sales
 * orders were made from the quote (TAK-0144), the final invoice leaves their material out: the orders invoice it, and
 * the open material is not invoiced until it is ordered.
 *
 * @phpstan-import-type Draft from InvoiceBook
 * @phpstan-import-type DraftLine from InvoiceBook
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
        private readonly QuoteOrderPlacer $orders,
        private readonly QuoteDeposits $deposits,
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
            $final = $this->finalDraft($this->book->fresh($locked->id));
            if (array_all($final['draft']['lines'] ?? [], static fn (array $line): bool => ($line['is_deposit'] ?? false) === true)) {
                throw QuoteRefused::text('nothing_to_invoice');
            }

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

        // The work order still adds its extra work, at most 200 lines and a heading.
        return $this->finalDraft($this->book->fresh($quote->id), InvoiceBook::MAX_LINES - WorkOrderExtras::MAX_LINES - 1);
    }

    /**
     * Refuses when the quote already has a final invoice (any status) that is not credited, or a deposit invoice that is
     * still a draft: that deposit would not be deducted and could be sent afterwards.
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
        foreach ($existing as $invoice) {
            if ($invoice['kind'] === 'factuur' && $invoice['deposit'] && ! $invoice['credited'] && $invoice['status'] === Invoice::DRAFT) {
                throw QuoteRefused::text('deposit_draft');
            }
        }
    }

    /**
     * The counting lines of the quote, minus the open deposit (per VAT rate). With sales orders of the quote only the
     * labour is left, minus what an order took over, and the quote discount went to the order (a discounted quote
     * converts as a whole). Under a post come its contents as lines of text, when the customer may see them and they fit.
     *
     * @param  int  $room  the number of lines that still fits; more would be cut off
     * @return array{draft: Draft, links: Links}
     */
    private function finalDraft(Quote $full, int $room = InvoiceBook::MAX_LINES): array
    {
        $english = $full->language === 'en';
        $withOrders = $this->orders->hasLiveOrder($full->id);
        $converted = $withOrders ? $this->orders->converted($full->id) : [];
        $lines = [];
        $contents = [];
        $base = [];
        foreach (self::billable($full, $withOrders, $converted) as ['line' => $line, 'quantity' => $quantity]) {
            $rate = $full->vatRateOf($line);
            $lines[] = self::draftLine($full, $line, $quantity);
            foreach (PostContents::of($line->installation, $line->description) as $content) {
                $contents[array_key_last($lines)][] = [
                    'description' => InvoiceLine::CONTENTS_PREFIX.PostContents::text($content), 'quantity_hundredths' => 0, 'unit_price_cents' => 0,
                    'vat_rate' => $line->vat_rate, 'revenue_group' => QuoteMath::GROUP_OF[$line->section] ?? 'overig',
                ];
            }
            $base[$rate] = ($base[$rate] ?? 0) + ($withOrders ? Money::mulDiv($line->amount_cents, $quantity, max(1, $line->quantity_hundredths)) : $line->amount_cents);
        }
        // A quote without orders deducts every open deposit as before; next to orders never more than this invoice holds.
        $open = $this->deposits->open($full->id);
        $minus = QuoteInstalment::query()->where('quote_id', $full->id)->exists() ? 'instalment_minus' : 'deposit_minus';
        $deductions = QuoteDeposits::lines(
            $open,
            $withOrders ? $base : array_fill_keys(array_column($open, 'rate'), PHP_INT_MAX),
            false,
            static fn (int $rate): string => QuoteText::get($english ? $minus.'_en' : $minus, ['number' => $full->number, 'rate' => $rate]),
            // Without a discount the base per rate is the real one: the deduction can then drop the total by exactly the deposit.
            $withOrders || ($full->discount_bp === 0 && $full->discount_cents === 0) ? $base : null,
        );
        if (count($lines) + count($deductions) + array_sum(array_map(count(...), $contents)) <= $room) {
            $lines = array_merge(...array_map(static fn (array $line, int $index): array => [$line, ...($contents[$index] ?? [])], $lines, array_keys($lines)));
        }

        return ['draft' => [
            ...$this->head($full),
            ...self::discount($full, $withOrders),
            'lines' => [...$lines, ...$deductions],
        ], 'links' => ['source' => 'offerte', 'quote_id' => $full->id]];
    }

    /**
     * What the final invoice of the quote brings in, deposits included: the amounts of finalDraft() without its texts and
     * deductions. Reads nothing and locks nothing, so it can be asked for many quotes.
     *
     * @param  array<string, array{hundredths: int, excl_cents: int}>  $converted  QuoteOrderPlacer::converted()
     * @return Draft
     */
    public static function agreed(Quote $full, bool $withOrders, array $converted): array
    {
        return [
            'language' => $full->language, 'vat_reverse_charge' => $full->vat_reverse_charge, ...self::discount($full, $withOrders),
            'lines' => array_map(static fn (array $row): array => self::draftLine($full, $row['line'], $row['quantity']), self::billable($full, $withOrders, $converted)),
        ];
    }

    /**
     * The lines of the quote the final invoice bills, each with the quantity (hundredths) that is left for it.
     *
     * @param  array<string, array{hundredths: int, excl_cents: int}>  $converted
     * @return list<array{line: QuoteLine, quantity: int}>
     */
    private static function billable(Quote $full, bool $withOrders, array $converted): array
    {
        $rows = [];
        foreach ($full->lines as $line) {
            if (! $line->counts() || ($withOrders && ! in_array($line->section, ['arbeid', 'post'], true))) {
                continue;
            }
            $quantity = $withOrders ? $line->quantity_hundredths - ($converted[$line->id]['hundredths'] ?? 0) : $line->quantity_hundredths;
            if (! $withOrders || $quantity > 0) {
                $rows[] = ['line' => $line, 'quantity' => $quantity];
            }
        }

        return $rows;
    }

    /**
     * @return DraftLine
     */
    private static function draftLine(Quote $full, QuoteLine $line, int $quantity): array
    {
        return [
            'article_id' => $line->article_id, 'code' => $line->code, 'description' => $line->description,
            'quantity_hundredths' => $quantity, 'unit' => $line->unit, 'unit_price_cents' => $line->netUnitPriceCents(),
            // The real rate: the invoice itself makes it 0 with reverse charge, and needs it when that is switched off (TAK-0435).
            'vat_rate' => $line->vat_rate, 'revenue_group' => QuoteMath::GROUP_OF[$line->section] ?? 'overig',
        ];
    }

    /**
     * @return array{discount_type: string, discount_bp: int, discount_cents: int, discount_note: string|null}
     */
    private static function discount(Quote $full, bool $withOrders): array
    {
        return $withOrders ? ['discount_type' => 'pct', 'discount_bp' => 0, 'discount_cents' => 0, 'discount_note' => null]
            : ['discount_type' => $full->discount_type, 'discount_bp' => $full->discount_bp, 'discount_cents' => $full->discount_cents, 'discount_note' => $full->discount_note];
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
            $key = $full->language === 'en' ? 'deposit_line_en' : 'deposit_line';

            return $this->partInvoice(
                $full, QuoteMath::depositSplit($amount, $full->vat_breakdown['vat'] ?? []),
                static fn (int $rate): string => QuoteText::get($key, ['number' => $full->number, 'rate' => $rate]),
                ['quote_number' => $full->number, 'amount_cents' => $amount], $userId,
            );
        });
    }

    /**
     * An invoice that asks a part of the quote before the final invoice, as a draft: the deposit or an instalment. In prices
     * incl. VAT, so the invoice and the payment link say exactly the agreed amount (TAK-0192, F-03).
     *
     * @param  list<array{rate: int, gross_cents: int, ...}>  $parts
     * @param  callable(int): string  $description  the text of the line for a VAT rate
     * @param  array{quote_number: string, amount_cents: int, instalment_id?: string}  $deposit
     *
     * @throws InvoiceRefused
     */
    public function partInvoice(Quote $full, array $parts, callable $description, array $deposit, ?string $userId): string
    {
        $lines = array_map(static fn (array $part): array => [
            'description' => $description($part['rate']),
            'quantity_hundredths' => 100, 'unit_price_cents' => $part['gross_cents'], 'vat_rate' => $part['rate'], 'revenue_group' => 'overig',
        ], $parts);

        return $this->invoices->create([...$this->head($full), 'prices_incl' => true, 'lines' => $lines], ['source' => 'offerte', 'quote_id' => $full->id, 'deposit' => $deposit], $userId)->id;
    }

    /**
     * After an acceptance: the deposit invoice, made final and mailed to the customer (as in the old app). Only with the
     * setting on, the module part "Aanbetalingsfactuur automatisch versturen bij akkoord" on (it needs Facturen), a deposit on the quote and no other invoice yet. A second try goes on where the first one stopped: a draft is made
     * final, a final one that was never sent is sent.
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
        $invoiceId = null;
        foreach ($this->quoteInvoices->forQuote($quote->id) as $existing) {
            if ($existing['kind'] === 'factuur' && ! $existing['credited']) {
                if (! $existing['deposit']) {
                    return;
                }
                $invoiceId = $existing['id'];
            }
        }
        $this->deliver($invoiceId ?? $this->depositInvoice($quote, $actor?->id), $actor);
    }

    /**
     * Makes a deposit or instalment invoice final and mails it. A second try goes on where the first one stopped.
     *
     * @throws InvoiceRefused
     */
    public function deliver(string $invoiceId, ?User $actor): void
    {
        $invoice = $this->invoices->fresh($invoiceId);
        $final = $invoice->isDraft() ? $this->lifecycle->finalize($invoice, $actor) : $invoice;
        $to = (string) ($final->customer['email'] ?? '');
        if ($final->sent_at === null && $to !== '' && $this->sender->canSend()) {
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
