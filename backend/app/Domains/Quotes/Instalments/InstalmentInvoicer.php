<?php

namespace App\Domains\Quotes\Instalments;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceRefused;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\QuoteDeposits;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteDecisionMail;
use App\Domains\Quotes\QuoteInvoicer;
use App\Domains\Quotes\QuoteLink;
use App\Domains\Quotes\QuoteMath;
use App\Domains\Quotes\QuoteRefused;
use App\Domains\Quotes\QuoteText;
use App\Domains\Settings\Modules;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderExtras;
use App\Domains\WorkOrders\WorkOrderInvoicer;
use App\Domains\WorkOrders\WorkOrderRefused;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Asks the instalments of an accepted quote (ADR 0176). Every instalment is an invoice that the final invoice deducts, as
 * the deposit always was; only the last one is the final invoice itself, once the job is done or when it is asked at the
 * delivery. All of them together never ask more than the quote.
 */
final class InstalmentInvoicer
{
    /** The part that finalizes and mails by itself (Beheer > Modules). */
    private const string AUTOMATIC = 'aanbetaling-automatisch';

    /** Refusals that mean the instalment is done: there is nothing left to ask. */
    public const array NOTHING_LEFT = ['instalment_settled', 'nothing_to_invoice', 'already_invoiced'];

    public function __construct(
        private readonly QuoteBook $book,
        private readonly QuoteInvoicer $invoicer,
        private readonly WorkOrderInvoicer $workOrders,
        private readonly WorkOrderExtras $extras,
        private readonly InvoiceSettings $invoiceSettings,
        private readonly PaymentSchedules $schedules,
        private readonly Modules $modules,
        private readonly QuoteLink $link,
        private readonly AuditLog $audit,
    ) {}

    /**
     * After an acceptance: the instalments due then. A second try goes on where the first one stopped.
     *
     * @throws QuoteRefused|InvoiceRefused|WorkOrderRefused
     */
    public function accepted(string $quoteId, ?User $actor): void
    {
        if (! $this->modules->isOn('facturen')) {
            return;
        }
        $quote = Quote::query()->select(Quote::COLUMNS)->whereKey($quoteId)->where('status', Quote::ACCEPTED)->whereNull('deleted_at')->first();
        foreach ($quote === null ? [] : QuoteInstalment::ofQuote($quote->id) as $row) {
            if ($quote !== null && $row->moment === PaymentSchedules::ACCEPTED && ! InstalmentPlans::finals($quote->id)->exists()) {
                try {
                    $this->ask($quote, $row, $actor, true);
                } catch (QuoteRefused $refused) {
                    // A sales order that is paid up front asked everything already: nothing to retry.
                    if (! in_array($refused->reason, self::NOTHING_LEFT, true)) {
                        throw $refused;
                    }
                    QuoteInstalment::query()->whereKey($row->id)->whereNull('reached_at')->update(['reached_at' => CarbonImmutable::now()]);
                }
            }
        }
    }

    /**
     * The moment of an instalment is there: its invoice, mailed at once when the plan says so and else prepared with a
     * notice to the company. The final invoice waits while Meerwerk of the job is undecided.
     *
     * @param  bool  $resume  mail an invoice that exists already but was not sent, for a second try of the acceptance
     *
     * @throws QuoteRefused|InvoiceRefused|WorkOrderRefused
     */
    public function ask(Quote $quote, QuoteInstalment $row, ?User $actor, bool $resume = false): void
    {
        $made = $this->prepare($quote, $row, $actor, true);
        if (($made['new'] || $resume) && $row->daysOf(PaymentSchedules::MAIL) !== null && ! $made['final'] && $this->modules->isOn(self::AUTOMATIC)) {
            $this->invoicer->deliver($made['invoice_id'], $actor);
        } elseif ($made['new']) {
            $this->tell($quote, "Termijn {$row->position} van offerte {$quote->number} staat klaar", [
                "Termijn {$row->position} ({$row->moment_name}) van offerte {$quote->number} is aan de beurt. De factuur staat als concept klaar: controleer hem en verstuur hem naar de klant.",
            ], '/app/facturen/'.$made['invoice_id']);
        }
    }

    /**
     * The invoice of an instalment as a draft; the one it has already when that still counts.
     *
     * @param  bool  $automatic  not asked by a person
     * @return array{invoice_id: string, new: bool, final: bool}
     *
     * @throws QuoteRefused|InvoiceRefused|WorkOrderRefused
     */
    public function prepare(Quote $quote, QuoteInstalment $row, ?User $actor, bool $automatic = false): array
    {
        $made = DB::transaction(function () use ($quote, $row, $actor): ?array {
            $locked = $this->book->lock($quote->id);
            $rows = QuoteInstalment::ofQuote($locked->id);
            $index = array_find_key($rows, static fn (QuoteInstalment $other): bool => $other->id === $row->id);
            if ($locked->status !== Quote::ACCEPTED || $index === null) {
                throw QuoteRefused::text('no_instalments');
            }
            $current = $rows[$index];
            if (isset(InstalmentPlans::liveInvoices([$current])[$current->invoice_id ?? ''])) {
                return ['invoice_id' => (string) $current->invoice_id, 'new' => false, 'final' => false];
            }
            if (InstalmentPlans::finals($locked->id)->exists()) {
                throw QuoteRefused::text('already_invoiced');
            }
            $today = CarbonImmutable::parse(CarbonImmutable::now('Europe/Amsterdam')->toDateString());
            if ($index === count($rows) - 1 && ($current->moment === PaymentSchedules::DELIVERY || InstalmentMoments::of($locked, $this->schedules->get()['material_days'], $today)->delivered())) {
                return null;
            }
            $full = $this->book->fresh($locked->id);
            $amounts = InstalmentPlans::planned($full->total_cents, $rows, InstalmentPlans::liveInvoices($rows));
            $asked = InstalmentPlans::asked($locked->id);
            $vat = $full->vat_breakdown['vat'] ?? [];
            $wanted = min($amounts[$index], $full->total_cents - $asked['total']);
            $parts = $wanted <= 0 ? [] : self::fit(self::split($wanted, array_sum(array_slice($amounts, 0, $index)), $vat), InstalmentPlans::grossByRate($vat), $asked['rates']);
            $amount = array_sum(array_column($parts, 'gross_cents'));
            if ($amount <= 0) {
                throw QuoteRefused::text('instalment_settled');
            }
            $key = $full->language === 'en' ? 'instalment_line_en' : 'instalment_line';
            $suffix = $current->description === null ? '' : ': '.$current->description;
            $invoiceId = $this->invoicer->partInvoice(
                $full, $parts,
                static fn (int $rate): string => QuoteText::get($key, ['number' => $full->number, 'rate' => $rate, 'position' => $index + 1, 'count' => count($rows)]).$suffix,
                ['quote_number' => $full->number, 'amount_cents' => $amount, 'instalment_id' => $current->id], $actor?->id,
            );
            $current->forceFill(['invoice_id' => $invoiceId, 'reached_at' => $current->reached_at ?? CarbonImmutable::now()])->save();

            return ['invoice_id' => $invoiceId, 'new' => true, 'final' => false];
        });
        // Outside the lock on the quote: the work order locks itself first and the quote after it.
        $made ??= ['invoice_id' => $this->finalInvoice($quote, $actor, $automatic), 'new' => true, 'final' => true];
        if ($made['new']) {
            QuoteInstalment::query()->whereKey($row->id)->whereNull('reached_at')->update(['reached_at' => CarbonImmutable::now()]);
            $this->audit->record('offerte_termijn_gefactureerd', $actor?->id, ['quote' => $quote->id, 'number' => $quote->number, 'instalment' => $row->position, 'invoice' => $made['invoice_id']]);
        }

        return $made;
    }

    /**
     * A notice to the company with a link to the screen; without an address nothing.
     *
     * @param  list<string>  $lines
     */
    public function tell(Quote $quote, string $subject, array $lines, string $path): void
    {
        $company = $this->invoiceSettings->profile()['email'];
        if (filter_var($company, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }
        $customer = trim((string) ($quote->customer['name'] ?? ''));
        $base = $this->link->base();
        Mail::to($company)->send(new QuoteDecisionMail($subject, implode("\n\n", array_filter([...$lines, $customer === '' ? '' : 'Klant: '.$customer, $base === '' ? '' : 'Openen: '.$base.$path]))));
    }

    /**
     * @throws QuoteRefused|InvoiceRefused|WorkOrderRefused
     */
    private function finalInvoice(Quote $quote, ?User $actor, bool $automatic): string
    {
        $workOrder = WorkOrder::live()->select(WorkOrder::COLUMNS)->where('quote_id', $quote->id)->orderByDesc('created_at')->first();
        if ($automatic && $workOrder !== null && $this->extras->hasOpen($workOrder->id)) {
            throw QuoteRefused::text('extras_open');
        }

        return $workOrder === null ? $this->invoicer->invoice($quote, $actor?->id) : $this->workOrders->invoice($workOrder, $actor)['invoice_id'];
    }

    /**
     * Keeps every VAT rate within what the quote still has on it, and moves the rest to the rates with room: an amount on
     * a rate that was invoiced completely would never be deducted.
     *
     * Where the rest of a rate would be a total that no final invoice can have, the amount moves one cent: then all
     * invoices together are the quote exactly.
     *
     * @param  list<array{rate: int, gross_cents: int}>  $parts
     * @param  array<int, int>  $quoted
     * @param  array<int, int>  $asked
     * @return list<array{rate: int, gross_cents: int}>
     */
    private static function fit(array $parts, array $quoted, array $asked): array
    {
        $wanted = array_column($parts, 'gross_cents', 'rate');
        $left = array_sum($wanted);
        $fitted = [];
        foreach ($quoted as $rate => $gross) {
            $fitted[$rate] = min($wanted[$rate] ?? 0, max(0, $gross - ($asked[$rate] ?? 0)));
            $left -= $fitted[$rate];
        }
        foreach ($quoted as $rate => $gross) {
            $more = min($left, max(0, $gross - ($asked[$rate] ?? 0)) - $fitted[$rate]);
            $fitted[$rate] += $more;
            $left -= $more;
        }
        $out = [];
        foreach ($fitted as $rate => $cents) {
            $room = max(0, $quoted[$rate] - ($asked[$rate] ?? 0));
            $step = $cents <= 0 ? null : array_find([0, -1, 1], static fn (int $step): bool => $cents + $step <= $room && QuoteDeposits::possibleTotal($room - $cents - $step, $rate));
            $cents += $step ?? 0;
            if ($cents > 0) {
                $out[] = ['rate' => $rate, 'gross_cents' => $cents];
            }
        }

        return $out;
    }

    /**
     * The amount per VAT rate. Counted from the start of the plan, so all instalments together have exactly the VAT of the
     * quote.
     *
     * @param  list<array{rate: int, excl_cents: int, vat_cents: int}>  $vat
     * @return list<array{rate: int, gross_cents: int}>
     */
    private static function split(int $amount, int $before, array $vat): array
    {
        $parts = [];
        foreach ([1 => $before + $amount, -1 => $before] as $sign => $cents) {
            foreach (QuoteMath::depositSplit($cents, $vat) as $part) {
                $parts[$part['rate']] = ($parts[$part['rate']] ?? 0) + $sign * $part['gross_cents'];
            }
        }
        if (array_any($parts, static fn (int $cents): bool => $cents < 0)) {
            $parts = array_column(QuoteMath::depositSplit($amount, $vat), 'gross_cents', 'rate');
        }
        $out = [];
        foreach ($parts as $rate => $cents) {
            if ($cents !== 0) {
                $out[] = ['rate' => $rate, 'gross_cents' => $cents];
            }
        }

        return $out;
    }
}
