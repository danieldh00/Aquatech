<?php

namespace App\Domains\Quotes\Instalments;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceRefused;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteDecisionMail;
use App\Domains\Quotes\QuoteInvoicer;
use App\Domains\Quotes\QuoteLink;
use App\Domains\Quotes\QuoteMath;
use App\Domains\Quotes\QuoteRefused;
use App\Domains\Quotes\QuoteText;
use App\Domains\Settings\Modules;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\WorkOrders\WorkOrder;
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

    public function __construct(
        private readonly QuoteBook $book,
        private readonly QuoteInvoicer $invoicer,
        private readonly WorkOrderInvoicer $workOrders,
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
                $this->ask($quote, $row, $actor);
            }
        }
    }

    /**
     * The moment of an instalment is there: its invoice, mailed at once when the plan says so and else prepared with a
     * notice to the company.
     *
     * @throws QuoteRefused|InvoiceRefused|WorkOrderRefused
     */
    public function ask(Quote $quote, QuoteInstalment $row, ?User $actor): void
    {
        $made = $this->prepare($quote, $row, $actor);
        if ($row->daysOf(PaymentSchedules::MAIL) !== null && ! $made['final'] && $this->modules->isOn(self::AUTOMATIC)) {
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
     * @return array{invoice_id: string, new: bool, final: bool}
     *
     * @throws QuoteRefused|InvoiceRefused|WorkOrderRefused
     */
    public function prepare(Quote $quote, QuoteInstalment $row, ?User $actor): array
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
            $amounts = InstalmentPlans::amounts($full->total_cents, array_map(static fn (QuoteInstalment $other): int => $other->pct_bp, $rows));
            $amount = min($amounts[$index], $full->total_cents - self::asked($locked->id));
            if ($amount <= 0) {
                throw QuoteRefused::text('instalment_settled');
            }
            $key = $full->language === 'en' ? 'instalment_line_en' : 'instalment_line';
            $suffix = $current->description === null ? '' : ': '.$current->description;
            $invoiceId = $this->invoicer->partInvoice(
                $full, self::split($amount, array_sum(array_slice($amounts, 0, $index)), $full->vat_breakdown['vat'] ?? []),
                static fn (int $rate): string => QuoteText::get($key, ['number' => $full->number, 'rate' => $rate, 'position' => $index + 1, 'count' => count($rows)]).$suffix,
                ['quote_number' => $full->number, 'amount_cents' => $amount, 'instalment_id' => $current->id], $actor?->id,
            );
            $current->forceFill(['invoice_id' => $invoiceId, 'reached_at' => $current->reached_at ?? CarbonImmutable::now()])->save();

            return ['invoice_id' => $invoiceId, 'new' => true, 'final' => false];
        });
        // Outside the lock on the quote: the work order locks itself first and the quote after it.
        $made ??= ['invoice_id' => $this->finalInvoice($quote, $actor), 'new' => true, 'final' => true];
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
    private function finalInvoice(Quote $quote, ?User $actor): string
    {
        $workOrder = WorkOrder::live()->select(WorkOrder::COLUMNS)->where('quote_id', $quote->id)->orderByDesc('created_at')->first();

        return $workOrder === null ? $this->invoicer->invoice($quote, $actor?->id) : $this->workOrders->invoice($workOrder, $actor)['invoice_id'];
    }

    /**
     * What the customer was asked for this quote so far, credit notes taken off: its own invoices, those of its sales orders,
     * and what an order that is paid up front still asks. Meerwerk and later additions to an order come on top of the quote.
     */
    private static function asked(string $quoteId): int
    {
        $orders = WebOrder::query()->select('id')->where('quote_id', $quoteId);
        $invoices = Invoice::query()->select(['id', 'total_cents'])->where('kind', Invoice::INVOICE)->whereNull('credited_at')->where('source', '<>', 'meerwerk')->whereNull('web_order_change_id')
            ->where(static fn ($query) => $query->where('quote_id', $quoteId)->orWhereIn('web_order_id', $orders))->get();
        $credits = Invoice::query()->select(['id', 'total_cents'])->where('kind', Invoice::CREDIT)->whereIn('credit_of_id', $invoices->pluck('id')->all())->where('status', '<>', Invoice::DRAFT)->get();
        $asked = array_sum(array_map(static fn (Invoice $invoice): int => $invoice->total_cents, [...$invoices->all(), ...$credits->all()]));
        $prepaid = WebOrder::query()->select(['id', 'total_incl_cents', 'deposit_deduction'])->where('quote_id', $quoteId)->where('status', '<>', WebOrder::CANCELLED)->where('payment_method', '<>', WebOrder::ON_ACCOUNT)
            ->whereNotIn('id', Invoice::query()->select('web_order_id')->whereNotNull('web_order_id')->where('kind', Invoice::INVOICE)->whereNull('credited_at'))->get();
        foreach ($prepaid as $order) {
            $asked += max(0, $order->total_incl_cents - array_sum($order->deposit_deduction ?? []));
        }

        return $asked;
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
