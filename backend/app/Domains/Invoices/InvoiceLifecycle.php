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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The steps of an invoice after the draft (ADR 0050): finalising (number without gaps, debtor, stock of a loose sale),
 * crediting (never more than what was invoiced) and paid or open again.
 *
 * @phpstan-type OpenLine array{line: InvoiceLine, left: int, whole: int}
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
                throw InvoiceRefused::text(isset($row->deposit['instalment_id']) ? 'instalment_too_much' : 'deposit_too_much');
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

            // With a settled deposit left the customer still keeps goods the deposit paid: the invoice counts until that is given back too.
            if ($original !== null && $this->creditedSoFar($original->id) >= $original->total_cents && ! $this->depositLeft($original)) {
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
     * A credit note for part of an invoice. `pick` gets every line with what is left of it and says per line, in the same
     * order, how much to credit: hundredths of its quantity, or cents for a line that lowers the invoice (a discount, a
     * settled deposit), because such a line is given back by amount. What comes above the rest of the invoice was paid by
     * its deposit and goes back to that. Null when nothing is picked. Same lock and limits as a full credit; an open draft
     * credit of the invoice is not reused. `links` and `intro` go on the credit note (a webshop return links itself, ADR 0052).
     *
     * @param  callable(list<OpenLine>): list<int>  $pick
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
     * @param  (callable(list<OpenLine>): list<int>)|null  $pick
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
        $rest = $original->total_cents - $this->creditedSoFar($original->id);
        if (! $wholeZero && $rest <= 0 && ! $this->depositLeft($original)) {
            if ($pick !== null) {
                return null;
            }
            throw InvoiceRefused::text('fully_credited', ['number' => (string) $original->number]);
        }
        $used = $this->credited($original->id);
        $open = [];
        foreach ($original->lines as $line) {
            [$key, $whole] = self::share($line, 1);
            $already = min($used[$key] ?? 0, $whole);
            $used[$key] = ($used[$key] ?? 0) - $already;
            $open[] = ['line' => $line, 'left' => $whole - $already, 'whole' => $whole];
        }
        $take = $pick === null ? array_column($open, 'left') : array_map(static fn (array $entry, int $picked): int => max(0, min($entry['left'], $picked)), $open, $pick($open));
        if ($pick !== null) {
            $take = self::withDeposit($original, $open, $take, $rest);
        }
        $lines = [];
        $last = $take === array_column($open, 'left');
        $part = 0;
        foreach ($open as $index => ['line' => $line, 'whole' => $whole]) {
            if ($take[$index] === 0) {
                continue;
            }
            $credited = self::creditLine($line, $take[$index], $whole);
            $part -= $line->is_deposit ? 0 : InvoiceMath::lineAmount($credited['quantity_hundredths'], $credited['unit_price_cents']);
            $lines[] = $credited;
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
            'settled_vat_number' => (string) ($original->customer['vat_number'] ?? ''),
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
        if ($pick !== null) {
            $this->settleDepositCent($credit, $rest);
        }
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
        $left = $this->credited($original->id, $credit->id);
        foreach ([[$credit, -1, 1], [$original, 1, -1]] as [$invoice, $side, $sign]) {
            foreach ($invoice->lines as $line) {
                [$key, $amount] = self::share($line, $side);
                $left[$key] = ($left[$key] ?? 0) + $sign * $amount;
            }
        }
        if (array_filter($left, static fn (int $amount): bool => $amount !== 0) !== []) {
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
     * A credit that gives a part of the deposit back takes exactly the rest of the invoice. With 21% VAT not every total
     * exists, so it can be a cent short; that cent goes on the VAT instead of staying open for the customer.
     */
    private function settleDepositCent(Invoice $credit, int $rest): void
    {
        $short = $rest + $credit->total_cents;
        $breakdown = $credit->vat_breakdown;
        if ($short < 1 || $short > 2 || ($breakdown['vat'] ?? []) === [] || ! $credit->lines->contains(static fn (InvoiceLine $line): bool => $line->is_deposit)) {
            return;
        }
        $breakdown['vat'][0]['vat_cents'] -= $short;
        foreach ($breakdown['categories'] ?? [] as $index => $row) {
            if ($row['rate'] === $breakdown['vat'][0]['rate']) {
                $breakdown['categories'][$index]['vat_cents'] -= $short;
                break;
            }
        }
        $credit->forceFill(['vat_cents' => $credit->vat_cents - $short, 'total_cents' => -$rest, 'vat_breakdown' => $breakdown])->save();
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

    /**
     * Notes on an open invoice that say when the customer may be reminded (Melding: TAK-0540).
     *
     * @param  array{handed_over_at?: CarbonImmutable|null, no_reminder_until?: CarbonImmutable|null}  $changes
     *
     * @throws InvoiceRefused
     */
    public function followUp(Invoice $invoice, array $changes, ?User $actor): Invoice
    {
        if ($invoice->isDraft()) {
            throw InvoiceRefused::text('draft_first');
        }
        if ($invoice->status !== Invoice::FINAL || $invoice->isCredit()) {
            throw InvoiceRefused::text('nothing_to_remind');
        }
        $invoice->forceFill($changes);
        if ($invoice->isDirty()) {
            $invoice->save();
            $this->audit->record('factuur_opvolging', $actor?->id, [
                'invoice' => $invoice->id, 'number' => (string) $invoice->number,
                'on_paper' => $invoice->handed_over_at !== null, 'no_reminder_until' => $invoice->no_reminder_until?->toDateString(),
            ]);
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
            [$key, $amount] = self::share($line, 1);
            $invoiced[$key] = ($invoiced[$key] ?? 0) + $amount;
        }
        // Pieces of an article at the invoiced price go back on the shelf (bookStock), whatever the line is called now.
        $pieces = [];
        foreach ([$original->lines, $this->creditedLines($original->id, $credit->id), $credit->lines] as $lines) {
            foreach ($lines as $line) {
                $key = $line->article_id.'|'.$line->unit_price_cents;
                $pieces[$key] = ($pieces[$key] ?? 0) + $line->quantity_hundredths;
            }
        }
        foreach ($credit->lines as $line) {
            $sold = $line->article_id !== null && $original->lines->contains(static fn (InvoiceLine $row): bool => $row->article_id === $line->article_id && $row->unit_price_cents === $line->unit_price_cents);
            if ($sold && $line->quantity_hundredths < 0 && $pieces[$line->article_id.'|'.$line->unit_price_cents] < 0) {
                throw InvoiceRefused::text('credit_qty_too_much', ['code' => $line->code ?? $line->description, 'number' => (string) $original->number]);
            }
        }
        $credited = $this->credited($original->id, $credit->id);
        foreach ($credit->lines as $line) {
            [$key, $amount] = self::share($line, -1);
            $credited[$key] = ($credited[$key] ?? 0) + $amount;
            // A line that is not on the invoice (a price correction, a goodwill amount) only counts in the total above.
            if ((isset($invoiced[$key]) || $line->is_deposit) && $credited[$key] > max(0, $invoiced[$key] ?? 0)) {
                throw InvoiceRefused::text('credit_qty_too_much', ['code' => $line->code ?? $line->description, 'number' => (string) $original->number]);
            }
        }
    }

    /**
     * What the final credit notes gave back so far, per key of share().
     *
     * @return array<string, int>
     */
    private function credited(string $originalId, ?string $exceptId = null): array
    {
        $sums = [];
        foreach ($this->creditedLines($originalId, $exceptId) as $line) {
            [$key, $amount] = self::share($line, -1);
            $sums[$key] = ($sums[$key] ?? 0) + $amount;
        }

        return $sums;
    }

    /**
     * The lines of the final credit notes of an invoice.
     *
     * @return Collection<int, InvoiceLine>
     */
    private function creditedLines(string $originalId, ?string $exceptId = null): Collection
    {
        return InvoiceLine::query()->select(InvoiceLine::COLUMNS)->whereIn('invoice_id', $this->finalCredits($originalId, $exceptId)->select(['id']))->get();
    }

    /**
     * What a line counts for when crediting: its quantity in hundredths under what it is and costs, or, for a line that
     * lowers the invoice, its amount in cents whatever the quantity and price, so a discount can be given back in parts.
     *
     * @param  1|-1  $side  1 for a line of an invoice, -1 for one of a credit note
     * @return array{string, int}
     */
    private static function share(InvoiceLine $line, int $side): array
    {
        $what = [mb_strtoupper((string) $line->code), trim($line->description), $line->vat_rate];
        if ($side * $line->amount_cents < 0) {
            return [implode('|', ['-', (int) $line->is_deposit, ...$what]), abs($line->amount_cents)];
        }

        return [implode('|', ['+', $line->unit_price_cents, ...$what]), $side * $line->quantity_hundredths];
    }

    /** Whether part of the deposit that was settled on this invoice is not given back yet. */
    private function depositLeft(Invoice $original): bool
    {
        $credited = null;
        $left = 0;
        foreach ($original->lines as $line) {
            if ($line->is_deposit && $line->amount_cents < 0) {
                $credited ??= $this->credited($original->id);
                [$key, $amount] = self::share($line, 1);
                $left += $amount - ($credited[$key] ?? 0);
                $credited[$key] = 0;
            }
        }

        return $left > 0;
    }

    /**
     * Gives back as much of the settled deposit as the credit comes above the rest of the invoice: the deposit paid that
     * part of the goods, so it is open again for the next invoice of the quote.
     *
     * @param  list<OpenLine>  $open
     * @param  list<int>  $take
     * @return list<int>
     */
    private static function withDeposit(Invoice $original, array $open, array $take, int $rest): array
    {
        foreach ($open as $index => ['line' => $line, 'left' => $left]) {
            if (! $line->is_deposit || $line->amount_cents >= 0) {
                continue;
            }
            $above = self::creditTotal($original, $open, $take) - max(0, $rest);
            if ($above <= 0) {
                break;
            }
            $rate = $original->vatRateOf($line);
            $take[$index] = min($left, $take[$index] + ($original->prices_incl ? $above : Money::mulDiv($above, 100, 100 + $rate)));
            // The VAT is rounded over the whole rate, so the net amount can be a cent short.
            while ($take[$index] < $left && self::creditTotal($original, $open, $take) > max(0, $rest)) {
                $take[$index]++;
            }
        }

        return array_values($take);
    }

    /**
     * What a credit note with this part of every line comes to, as a positive amount.
     *
     * @param  list<OpenLine>  $open
     * @param  array<int, int>  $take
     */
    private static function creditTotal(Invoice $original, array $open, array $take): int
    {
        $lines = [];
        foreach ($open as $index => ['line' => $line, 'whole' => $whole]) {
            if (($take[$index] ?? 0) > 0) {
                $lines[] = [...self::creditLine($line, $take[$index], $whole), 'vat_rate' => $original->vatRateOf($line)];
            }
        }
        $regular = -array_sum(array_map(static fn (array $line): int => $line['is_deposit'] ? 0 : InvoiceMath::lineAmount($line['quantity_hundredths'], $line['unit_price_cents']), $lines));
        $all = array_sum($original->lines->map(static fn (InvoiceLine $line): int => $line->is_deposit ? 0 : $line->amount_cents)->all());
        $fixed = $original->discount_type === 'amount' && $all > 0 ? Money::mulDiv($original->discount_total_cents, max(0, $regular), $all) : 0;

        return -InvoiceMath::totals($lines, $original->prices_incl, $original->discount_type === 'amount' ? 'amount' : 'pct', $original->discount_bp, $fixed)['total_cents'];
    }

    /**
     * The line of a credit note for `$take` of an invoice line, in the unit of share().
     *
     * @return array{article_id: string|null, code: string|null, description: string, quantity_hundredths: int, unit: string|null, unit_price_cents: int, vat_rate: int, revenue_group: string, is_deposit: bool}
     */
    private static function creditLine(InvoiceLine $line, int $take, int $whole): array
    {
        $byAmount = $line->amount_cents < 0;
        $split = $byAmount && $take !== $whole;

        return [
            'article_id' => $line->article_id, 'code' => $line->code, 'description' => $line->description,
            'quantity_hundredths' => match (true) {
                $split => -100,
                $byAmount => -$line->quantity_hundredths,
                default => -$take,
            },
            'unit' => $line->unit, 'unit_price_cents' => $split ? -$take : $line->unit_price_cents, 'vat_rate' => $line->vat_rate,
            'revenue_group' => $line->revenue_group, 'is_deposit' => $line->is_deposit,
        ];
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
        $sold = [];
        foreach ($original === null ? [] : $original->lines as $line) {
            $sold[$line->article_id.'|'.$line->unit_price_cents] = true;
        }
        $booked = false;
        foreach ($invoice->lines as $line) {
            $article = $line->article_id === null ? null : ($stocked[$line->article_id] ?? null);
            // A credit at another price than the invoice corrects the price: no goods come back.
            if ($article === null || $line->quantity_hundredths === 0 || ($original !== null && ! isset($sold[$line->article_id.'|'.$line->unit_price_cents]))) {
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
