<?php

namespace App\Domains\Invoices;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\DebtorRegistry;
use App\Domains\Quotes\Instalments\InstalmentPlans;
use App\Domains\Quotes\QuoteStockOwner;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockMovement;
use App\Models\User;
use App\Support\Money;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The steps of an invoice after the draft (ADR 0050): finalising (number without gaps, debtor, stock of a loose sale),
 * crediting (never more than what was invoiced) and paid or open again.
 */
final class InvoiceLifecycle
{
    public function __construct(
        private readonly InvoiceBook $book,
        private readonly InvoiceSettings $settings,
        private readonly DebtorRegistry $debtors,
        private readonly ArticleDirectory $articles,
        private readonly StockLedger $stock,
        private readonly QuoteStockOwner $quoteStock,
        private readonly AuditLog $audit,
        private readonly Tenancy $tenancy,
    ) {}

    /**
     * Makes a draft final: checks it, gives it the next number of its prefix and year and locks it. One writer per
     * prefix and year at a time (advisory lock), so numbers follow each other without gaps.
     *
     * @throws InvoiceRefused
     */
    public function finalize(Invoice $invoice, ?User $actor): Invoice
    {
        $done = DB::transaction(function () use ($invoice, $actor): Invoice {
            // Lock first, then read: a save that was just ahead is in what is finalised.
            Invoice::query()->select(['id'])->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $row = $this->book->fresh($invoice->id);
            if (! $row->isDraft()) {
                throw InvoiceRefused::text('already_final');
            }
            if (trim($row->customer_name) === '') {
                throw InvoiceRefused::text('no_customer', status: 422, field: 'customer.name');
            }
            if ($row->lines->isEmpty()) {
                throw InvoiceRefused::text('no_lines', status: 422, field: 'lines');
            }
            if (InstalmentPlans::asksTooMuch($row)) {
                throw InvoiceRefused::text('instalment_too_much');
            }
            if ($row->vat_reverse_charge) {
                // A final invoice says what was invoiced: 0% on every line. Only the draft remembers the real rates.
                InvoiceLine::query()->where('invoice_id', $row->id)->where('vat_rate', '!=', 0)->update(['vat_rate' => 0]);
                $row->load('lines');
            }
            $original = null;
            if ($row->isCredit() && $row->credit_of_id !== null) {
                $original = $this->book->fresh($row->credit_of_id);
                $this->settleRemainder($row, $original);
                $this->checkCredit($row, $original);
            }

            $prefix = $this->settings->get()['prefix'];
            $year = (int) $row->invoice_date->format('Y');
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['invoices:'.$this->tenancy->id().':'.$prefix.':'.$year]);
            $highest = Invoice::query()->where('number_prefix', $prefix)->where('number_year', $year)->max('number_sequence');
            $sequence = (is_numeric($highest) ? (int) $highest : 0) + 1;
            $number = sprintf('%s%d-%04d', $prefix, $year, $sequence);

            $debtorId = $row->debtor_id ?? $this->debtors->ensure(
                [...$row->customer],
                $row->customer_id,
                null,
                $row->source === 'webshop' ? 'webshop' : 'factuur',
            )?->id;

            $booked = $this->bookStock($row, $original, $number, $actor);
            $now = CarbonImmutable::now();
            $row->forceFill([
                'number' => $number,
                'number_prefix' => $prefix,
                'number_year' => $year,
                'number_sequence' => $sequence,
                'status' => Invoice::FINAL,
                'finalized_at' => $now,
                'debtor_id' => $debtorId,
                'stock_booked' => $booked,
            ])->save();

            if ($original !== null && $this->creditedSoFar($original->id) >= $original->total_cents) {
                $original->forceFill(['credited_at' => $now])->save();
            }
            $this->audit->record('factuur_definitief', $actor?->id, ['invoice' => $row->id, 'number' => $number, 'total_cents' => $row->total_cents]);

            return $row;
        });

        InvoiceFinalized::dispatch($done->id);

        return $this->book->fresh($done->id);
    }

    /**
     * A draft credit note for a final invoice with what is not credited yet; an open draft credit is returned again.
     *
     * @throws InvoiceRefused
     */
    public function credit(Invoice $invoice, ?User $actor): Invoice
    {
        // One credit at a time per invoice: two requests at once would otherwise both make a draft credit.
        return DB::transaction(function () use ($invoice, $actor): Invoice {
            Invoice::query()->select(['id'])->whereKey($invoice->id)->lockForUpdate()->first();

            return $this->makeCredit($invoice, $actor) ?? throw InvoiceRefused::text('fully_credited', ['number' => (string) $invoice->number]);
        });
    }

    /**
     * A credit note for part of an invoice: `pick` says per line, in order, how much of what is left (in hundredths,
     * positive) to credit. Null when nothing is picked. Same lock and limits as a full credit; an open draft credit of
     * the invoice is not reused. `links` and `intro` go on the credit note (a webshop return links itself, ADR 0052).
     *
     * @param  callable(InvoiceLine, int): int  $pick
     * @param  array{web_return_id?: string}  $links
     *
     * @throws InvoiceRefused
     */
    public function creditPart(Invoice $invoice, callable $pick, array $links, string $intro, ?User $actor): ?Invoice
    {
        return DB::transaction(function () use ($invoice, $pick, $links, $intro, $actor): ?Invoice {
            Invoice::query()->select(['id'])->whereKey($invoice->id)->lockForUpdate()->first();

            return $this->makeCredit($invoice, $actor, $pick, $links, $intro);
        });
    }

    /**
     * @param  (callable(InvoiceLine, int): int)|null  $pick
     * @param  array{web_return_id?: string}  $links
     */
    private function makeCredit(Invoice $invoice, ?User $actor, ?callable $pick = null, array $links = [], ?string $intro = null): ?Invoice
    {
        if ($invoice->isDraft()) {
            throw InvoiceRefused::text('draft_credit');
        }
        if ($invoice->isCredit()) {
            throw InvoiceRefused::text('credit_credit');
        }
        $open = $pick === null ? Invoice::query()->where('credit_of_id', $invoice->id)->where('status', Invoice::DRAFT)->value('id') : null;
        if (is_string($open)) {
            return $this->book->fresh($open);
        }
        $original = $this->book->fresh($invoice->id);
        // An invoice of zero (its deposit covered everything) can be credited as a whole once.
        $wholeZero = $pick === null && $original->total_cents === 0 && $original->credited_at === null;
        if (! $wholeZero && $this->creditedSoFar($original->id) >= $original->total_cents) {
            if ($pick !== null) {
                return null;
            }
            throw InvoiceRefused::text('fully_credited', ['number' => (string) $original->number]);
        }
        $used = $this->creditedQuantities($original->id);
        $lines = [];
        $last = true;
        $part = 0;
        foreach ($original->lines as $line) {
            $key = self::lineKey($line);
            $already = min($used[$key] ?? 0, $line->quantity_hundredths);
            $used[$key] = ($used[$key] ?? 0) - $already;
            $left = $line->quantity_hundredths - $already;
            if ($pick !== null && $left > 0) {
                $picked = max(0, min($left, $pick($line, $left)));
                $last = $last && $picked === $left;
                $left = $picked;
            }
            if ($left === 0) {
                continue;
            }
            $part += $line->is_deposit ? 0 : InvoiceMath::lineAmount($left, $line->unit_price_cents);
            $lines[] = [
                'article_id' => $line->article_id, 'code' => $line->code, 'description' => $line->description, 'quantity_hundredths' => -$left,
                'unit' => $line->unit, 'unit_price_cents' => $line->unit_price_cents, 'vat_rate' => $line->vat_rate,
                'revenue_group' => $line->revenue_group, 'is_deposit' => $line->is_deposit,
            ];
        }
        if ($lines === []) {
            if ($pick !== null) {
                return null;
            }
            throw InvoiceRefused::text('fully_credited', ['number' => (string) $original->number]);
        }
        $english = $original->language === 'en';
        $credit = $this->book->create([
            'customer_id' => $original->customer_id,
            'invoice_date' => CarbonImmutable::now('Europe/Amsterdam')->toDateString(),
            'payment_days' => $original->payment_days,
            'language' => $original->language,
            'reference' => $original->reference,
            'customer' => $original->customer,
            'intro' => $intro ?? ($english ? 'Credit note for invoice ' : 'Creditering van factuur ').$original->number,
            'notes' => $original->notes,
            'prices_incl' => $original->prices_incl,
            'vat_reverse_charge' => $original->vat_reverse_charge,
            'discount_type' => $original->discount_type === 'amount' ? 'amount' : 'pct',
            'discount_bp' => $original->discount_bp,
            'discount_cents' => $original->discount_type === 'amount' ? $this->discountPart($original, $part, $last) : 0,
            'discount_note' => $original->discount_note,
            'lines' => $lines,
        ], [
            'kind' => Invoice::CREDIT, 'credit_of_id' => $original->id, 'debtor_id' => $original->debtor_id, 'source' => $original->source,
            'web_order_id' => $original->web_order_id, 'quote_id' => $original->quote_id, 'work_order_id' => $original->work_order_id,
            'web_return_id' => $links['web_return_id'] ?? null,
        ], $actor?->id);
        $this->settleRemainder($credit, $original);
        $this->audit->record('factuur_credit_klaargezet', $actor?->id, ['invoice' => $original->id, 'credit' => $credit->id]);

        return $credit;
    }

    /**
     * The share of a fixed discount for a credit of `$part` of the regular lines: in proportion, and for the last credit
     * what the credits before it left.
     */
    private function discountPart(Invoice $original, int $part, bool $last): int
    {
        $regular = array_sum($original->lines->map(static fn (InvoiceLine $line): int => $line->is_deposit ? 0 : $line->amount_cents)->all());
        if ($regular <= 0 || $original->discount_total_cents <= 0) {
            return $original->discount_cents;
        }
        $given = -(int) $this->finalCredits($original->id)->sum('discount_total_cents');
        $left = max(0, $original->discount_total_cents - $given);

        return $last ? $left : min($left, Money::mulDiv($original->discount_total_cents, $part, $regular));
    }

    /**
     * The credit that takes the last pieces of an invoice gets exactly what the credits before it left: every credit
     * rounds its own VAT, so together they could be a cent more or less than the invoice. Only for a rounding
     * difference: a credit with other amounts stays as it is.
     */
    private function settleRemainder(Invoice $credit, Invoice $original): void
    {
        $before = $this->finalCredits($original->id, $credit->id)->get(['id', 'subtotal_cents', 'discount_total_cents', 'excl_cents', 'vat_cents', 'total_cents', 'vat_breakdown']);
        if ($before->isEmpty()) {
            return;
        }
        $left = $this->creditedQuantities($original->id, $credit->id);
        foreach ($credit->lines as $line) {
            $left[self::lineKey($line)] = ($left[self::lineKey($line)] ?? 0) - $line->quantity_hundredths;
        }
        foreach ($original->lines as $line) {
            $left[self::lineKey($line)] = ($left[self::lineKey($line)] ?? 0) - $line->quantity_hundredths;
        }
        if (array_filter($left, static fn (int $quantity): bool => $quantity !== 0) !== []) {
            return;
        }
        $rest = [
            'subtotal_cents' => -$original->subtotal_cents - $before->sum(static fn (Invoice $row): int => $row->subtotal_cents),
            'discount_total_cents' => -$original->discount_total_cents - $before->sum(static fn (Invoice $row): int => $row->discount_total_cents),
            'excl_cents' => -$original->excl_cents - $before->sum(static fn (Invoice $row): int => $row->excl_cents),
            'vat_cents' => -$original->vat_cents - $before->sum(static fn (Invoice $row): int => $row->vat_cents),
            'total_cents' => -$original->total_cents - $before->sum(static fn (Invoice $row): int => $row->total_cents),
        ];
        // Per credit and VAT rate at most a cent of rounding on the discount and one on the VAT.
        $margin = 2 * ($before->count() + 1) * count(InvoiceMath::VAT_RATES);
        if ($rest['total_cents'] > 0 || abs($rest['total_cents'] - $credit->total_cents) > $margin || abs($rest['excl_cents'] - $credit->excl_cents) > $margin) {
            return;
        }
        $vat = [];
        $categories = [];
        foreach ([$original, ...$before->all()] as $invoice) {
            foreach ($invoice->vat_breakdown['vat'] ?? [] as $row) {
                $vat[$row['rate']] ??= ['rate' => $row['rate'], 'excl_cents' => 0, 'vat_cents' => 0];
                $vat[$row['rate']]['excl_cents'] -= $row['excl_cents'];
                $vat[$row['rate']]['vat_cents'] -= $row['vat_cents'];
            }
            foreach ($invoice->vat_breakdown['categories'] ?? [] as $row) {
                $key = InvoiceMath::key($row['group'], $row['rate']);
                $categories[$key] ??= ['group' => $row['group'], 'rate' => $row['rate'], 'excl_cents' => 0, 'vat_cents' => 0];
                $categories[$key]['excl_cents'] -= $row['excl_cents'];
                $categories[$key]['vat_cents'] -= $row['vat_cents'];
            }
        }
        $used = static fn (array $row): bool => $row['excl_cents'] !== 0 || $row['vat_cents'] !== 0;
        $credit->forceFill([...$rest, 'vat_breakdown' => ['vat' => array_values(array_filter($vat, $used)), 'categories' => array_values(array_filter($categories, $used))]])->save();
    }

    /**
     * @return Builder<Invoice>
     */
    private function finalCredits(string $originalId, ?string $exceptId = null): Builder
    {
        return Invoice::query()->where('credit_of_id', $originalId)->where('status', '!=', Invoice::DRAFT)
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId));
    }

    /**
     * Paid or open again. Putting an invoice the customer paid online back to open needs a confirmation.
     *
     * @param  'handmatig'|'online'|'webshop'  $via
     *
     * @throws InvoiceRefused
     */
    public function setPaid(Invoice $invoice, bool $paid, ?CarbonImmutable $date, ?User $actor, bool $confirmOnline = false, string $via = 'handmatig'): Invoice
    {
        if ($invoice->isDraft()) {
            throw InvoiceRefused::text('draft_first');
        }
        if (! $paid && $invoice->status === Invoice::PAID && in_array($invoice->paid_via, ['online', 'webshop'], true) && ! $confirmOnline) {
            throw InvoiceRefused::text('paid_online', reason: 'confirm_required');
        }
        $changed = $invoice->status !== ($paid ? Invoice::PAID : Invoice::FINAL);
        $invoice->forceFill([
            'status' => $paid ? Invoice::PAID : Invoice::FINAL,
            'paid_at' => $paid ? ($date ?? CarbonImmutable::now()) : null,
            'paid_via' => $paid ? $via : null,
        ])->save();
        if ($changed) {
            $this->audit->record($paid ? 'factuur_betaald' : 'factuur_onbetaald', $actor?->id, ['invoice' => $invoice->id, 'number' => (string) $invoice->number]);
        }
        if ($changed && $paid && $invoice->deposit !== null && $invoice->quote_id !== null) {
            QuoteDepositPaid::dispatch($invoice->quote_id);
        }

        return $this->book->fresh($invoice->id);
    }

    /** What the final credit notes of an invoice add up to, as a positive amount. */
    public function creditedSoFar(string $originalId, ?string $exceptId = null): int
    {
        return -(int) $this->finalCredits($originalId, $exceptId)->sum('total_cents');
    }

    /**
     * A credit note may never, with the final credits before it, come above the invoice: in total or per line.
     *
     * @throws InvoiceRefused
     */
    private function checkCredit(Invoice $credit, Invoice $original): void
    {
        // Lock the original, so two credit notes are never finalised against the same remainder.
        Invoice::query()->select(['id'])->whereKey($original->id)->lockForUpdate()->first();
        if ($this->creditedSoFar($original->id, $credit->id) - $credit->total_cents > $original->total_cents) {
            throw InvoiceRefused::text('credit_too_much', ['number' => (string) $original->number]);
        }
        $invoiced = [];
        foreach ($original->lines as $line) {
            $invoiced[self::lineKey($line)] = ($invoiced[self::lineKey($line)] ?? 0) + $line->quantity_hundredths;
        }
        $credited = $this->creditedQuantities($original->id, $credit->id);
        foreach ($credit->lines as $line) {
            $key = self::lineKey($line);
            $credited[$key] = ($credited[$key] ?? 0) - $line->quantity_hundredths;
            if ($credited[$key] > max(0, $invoiced[$key] ?? 0)) {
                throw InvoiceRefused::text('credit_qty_too_much', ['code' => $line->code ?? $line->description, 'number' => (string) $original->number]);
            }
        }
    }

    /**
     * Quantities credited so far per line key (positive).
     *
     * @return array<string, int>
     */
    private function creditedQuantities(string $originalId, ?string $exceptId = null): array
    {
        $ids = $this->finalCredits($originalId, $exceptId)->pluck('id')->all();
        $sums = [];
        if ($ids === []) {
            return $sums;
        }
        foreach (InvoiceLine::query()->select(InvoiceLine::COLUMNS)->whereIn('invoice_id', $ids)->get() as $line) {
            $sums[self::lineKey($line)] = ($sums[self::lineKey($line)] ?? 0) - $line->quantity_hundredths;
        }

        return $sums;
    }

    private static function lineKey(InvoiceLine $line): string
    {
        return implode('|', [mb_strtoupper((string) $line->code), trim($line->description), $line->unit_price_cents, $line->vat_rate]);
    }

    private function booksItself(Invoice $invoice): bool
    {
        if ($invoice->source === 'offerte') {
            return $invoice->deposit === null && $invoice->quote_id !== null && $this->quoteStock->invoiceBooksStock($invoice->quote_id);
        }

        return $invoice->source === 'handmatig';
    }

    /**
     * A loose sale takes its articles out of stock; a credit note books back only what its invoice booked. Invoices of
     * webshop orders and work orders leave the stock alone: that happened at shipping or on the work order. So does the
     * invoice of a quote that has a work order or a live sales order; a quote invoice without either books like a loose
     * sale (Melding: TAK-0331), except a deposit invoice, which carries no articles.
     */
    private function bookStock(Invoice $invoice, ?Invoice $original, string $number, ?User $actor): bool
    {
        if ($invoice->isCredit() ? ($original === null || ! $original->stock_booked) : ! $this->booksItself($invoice)) {
            return false;
        }
        $ids = array_values(array_unique(array_filter($invoice->lines->pluck('article_id')->all(), 'is_string')));
        if ($ids === []) {
            return false;
        }
        $articles = $this->articles->byIds($ids);
        $stocked = array_filter($articles, static fn (array $article): bool => ! $article['archived'] && ! $article['is_group'] && $article['stock_managed']);
        $this->stock->lockArticles(array_keys($stocked));
        $booked = false;
        foreach ($invoice->lines as $line) {
            $article = $line->article_id === null ? null : ($stocked[$line->article_id] ?? null);
            if ($article === null || $line->quantity_hundredths === 0) {
                continue;
            }
            $delta = -$line->quantity_hundredths * intdiv(Quantity::SCALE, 100);
            $this->stock->bookFor($article, $delta, $delta < 0 ? StockMovement::ISSUE : StockMovement::RETURN, 'factuur:'.$invoice->id,
                ($invoice->isCredit() ? 'Creditfactuur ' : 'Factuur ').$number, $actor);
            $booked = true;
        }

        return $booked;
    }
}
