<?php

namespace App\Domains\Quotes\Instalments;

use App\Domains\Invoices\Invoice;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteRefused;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The payment plan stored with a quote (ADR 0176): its instalments, their amounts and where each one stands. The status
 * is never stored; it follows from the invoice of the instalment.
 *
 * @phpstan-import-type Plan from PaymentSchedules
 * @phpstan-import-type Row from PaymentSchedules
 */
final class InstalmentPlans
{
    public const string WAITING = 'wacht';

    public const string DUE = 'aan_de_beurt';

    public const string PREPARED = 'klaargezet';

    public const string REQUESTED = 'aangevraagd';

    public const string PAID = 'betaald';

    /** Invoiced with the rest: the final invoice came before this instalment was asked. */
    public const string SETTLED = 'verrekend';

    public const array STATUSES = [
        self::WAITING => 'Nog niet aan de beurt', self::DUE => 'Aan de beurt', self::PREPARED => 'Klaar om te controleren',
        self::REQUESTED => 'Aangevraagd', self::PAID => 'Betaald', self::SETTLED => 'Verrekend op de eindfactuur',
    ];

    /** The VAT rates 21, 9 and 0 can each move an instalment one cent. */
    private const int ROUNDING_CENTS = 3;

    public function __construct(private readonly PaymentSchedules $schedules) {}

    /**
     * The amounts of the instalments, incl. VAT. A plan of exactly 100% adds up to the total: the last one takes the rounding.
     *
     * @param  list<int>  $percentages  basis points
     * @return list<int>
     */
    public static function amounts(int $totalCents, array $percentages): array
    {
        $total = max(0, $totalCents);
        $amounts = array_map(static fn (int $bp): int => Money::mulDiv($total, $bp, Money::WHOLE_BP), $percentages);
        if ($amounts !== [] && array_sum($percentages) === Money::WHOLE_BP) {
            $last = count($amounts) - 1;
            $amounts[$last] = max(0, $total - array_sum(array_slice($amounts, 0, $last)));
        }

        return $amounts;
    }

    /**
     * The amounts of a stored plan. An instalment can be invoiced a cent beside its share, so the final invoice can close
     * the quote exactly (InstalmentInvoicer::fit); the last instalment takes that difference.
     *
     * @param  list<QuoteInstalment>  $rows
     * @param  array<string, Invoice>  $live
     * @return list<int>
     */
    public static function planned(int $totalCents, array $rows, array $live): array
    {
        $amounts = self::amounts($totalCents, array_map(static fn (QuoteInstalment $row): int => $row->pct_bp, $rows));
        $last = count($rows) - 1;
        foreach ($rows as $index => $row) {
            $invoiced = ($live[$row->invoice_id ?? ''] ?? null)?->deposit['amount_cents'] ?? null;
            // One cent per VAT rate at most; a bigger difference is an instalment that was capped.
            if ($index < $last && $invoiced !== null && abs($invoiced - $amounts[$index]) <= self::ROUNDING_CENTS) {
                $amounts[$last] += $amounts[$index] - $invoiced;
                $amounts[$index] = $invoiced;
            }
        }

        return array_values($amounts);
    }

    /**
     * The plan of a quote as a draft (for a copy); null without one.
     *
     * @return Plan|null
     */
    public function planOf(Quote $quote): ?array
    {
        $rows = QuoteInstalment::ofQuote($quote->id);

        return $rows === [] ? null : [
            'schedule' => $quote->payment_schedule, 'method' => $quote->payment_method ?? PaymentSchedules::TRANSFER,
            'rows' => array_map(static fn (QuoteInstalment $row): array => [
                'pct_bp' => $row->pct_bp, 'moment' => $row->moment, 'due_on' => $row->due_on?->toDateString(), 'description' => $row->description, 'events' => $row->events,
            ], $rows),
        ];
    }

    /**
     * Replaces the plan of a quote that is not accepted yet.
     *
     * @param  Plan|null  $plan
     * @param  string|null  $copyOf  the quote this one is a copy of: its moments stay usable too
     *
     * @throws QuoteRefused
     */
    public function store(Quote $quote, ?array $plan, ?string $copyOf = null): void
    {
        $rows = $plan === null ? [] : $plan['rows'];
        $names = $this->checked($rows, QuoteInstalment::ofQuote($copyOf ?? $quote->id));
        QuoteInstalment::query()->where('quote_id', $quote->id)->delete();
        foreach ($rows as $index => $row) {
            (new QuoteInstalment)->forceFill(['quote_id' => $quote->id, 'position' => $index + 1, ...self::columns($row, $names[$row['moment']])])->save();
        }
        $this->storeHead($quote, $rows === [] ? null : $plan);
        if ($quote->status === Quote::SENT) {
            // The customer can accept it at any moment.
            self::assertDated($quote->id);
        }
    }

    /**
     * A draft may miss the date of an instalment (a schedule cannot hold one). Sent or accepted it may not: nobody would
     * ever ask that instalment.
     *
     * @throws QuoteRefused
     */
    public static function assertDated(string $quoteId): void
    {
        if (QuoteInstalment::query()->where('quote_id', $quoteId)->where('moment', PaymentSchedules::ON_DATE)->whereNull('due_on')->exists()) {
            throw QuoteRefused::text('instalment_date_missing', status: 422);
        }
    }

    /**
     * Changes the plan of an accepted quote. What was invoiced stays as it is; the rest can change until the final invoice.
     *
     * @param  string|null  $schedule  the name of the schedule
     * @param  list<array{id: string|null, row: Row}>  $input
     *
     * @throws QuoteRefused
     */
    public function change(Quote $quote, ?string $schedule, string $method, array $input): void
    {
        DB::transaction(function () use ($quote, $schedule, $method, $input): void {
            $locked = Quote::query()->select(Quote::COLUMNS)->whereKey($quote->id)->whereNull('deleted_at')->lockForUpdate()->firstOrFail();
            $stored = QuoteInstalment::ofQuote($locked->id);
            if ($locked->status !== Quote::ACCEPTED || $stored === []) {
                throw QuoteRefused::text('no_instalments');
            }
            if (self::finals($locked->id)->exists()) {
                throw QuoteRefused::text('already_invoiced');
            }
            $rows = array_column($input, 'row');
            foreach ($rows as $index => $row) {
                if ($row['moment'] === PaymentSchedules::ON_DATE && $row['due_on'] === null) {
                    throw QuoteRefused::text('instalment_date', status: 422, field: 'rows.'.$index.'.due_on');
                }
            }
            $names = $this->checked($rows, $stored);
            $byId = [];
            foreach ($stored as $row) {
                $byId[$row->id] = $row;
            }
            $live = self::liveInvoices($stored);
            $kept = [];
            foreach ($input as $index => ['id' => $id, 'row' => $row]) {
                $current = $byId[$id ?? ''] ?? null;
                if ($current !== null && isset($kept[$current->id])) {
                    $current = null;
                }
                $target = $current ?? (new QuoteInstalment)->forceFill(['quote_id' => $locked->id]);
                $moved = $current === null || $current->moment !== $row['moment'] || $current->due_on?->toDateString() !== $row['due_on'];
                if ($current !== null && isset($live[$current->invoice_id ?? ''])) {
                    if ($moved || $current->pct_bp !== $row['pct_bp']) {
                        throw QuoteRefused::text('instalment_invoiced', ['number' => $current->position]);
                    }
                }
                $target->forceFill([
                    'position' => $index + 1, ...self::columns($row, $names[$row['moment']]),
                    ...($moved ? ['reached_at' => null, 'noticed_at' => null] : []),
                ])->save();
                $kept[$target->id] = true;
            }
            foreach ($stored as $row) {
                if (! isset($kept[$row->id])) {
                    if (isset($live[$row->invoice_id ?? ''])) {
                        throw QuoteRefused::text('instalment_invoiced', ['number' => $row->position]);
                    }
                    $row->delete();
                }
            }
            $this->storeHead($locked, ['schedule' => $schedule, 'method' => $method, 'rows' => $rows]);
        });
    }

    /**
     * The plan of a quote for the screen; null without one.
     *
     * @return array<string, mixed>|null
     */
    public function view(Quote $quote): ?array
    {
        $rows = QuoteInstalment::ofQuote($quote->id);
        if ($rows === []) {
            return null;
        }
        $live = self::liveInvoices($rows);
        $amounts = self::planned($quote->total_cents, $rows, $live);
        /** @var list<Invoice> $finals */
        $finals = array_values(self::finals($quote->id)->select(['id', 'number', 'status', 'total_cents', 'due_date', 'sent_at', 'created_at'])->orderBy('created_at')->get()->all());
        $accepted = $quote->status === Quote::ACCEPTED;
        // An own invoice on the last instalment means it was asked before the job was done; then the final invoice is the settlement.
        $last = count($rows) - 1;
        $out = [];
        foreach ($rows as $index => $row) {
            $invoices = isset($live[$row->invoice_id ?? '']) ? [$live[$row->invoice_id ?? '']] : ($index === $last ? $finals : []);
            $status = match (true) {
                $invoices !== [] => self::statusOf($invoices),
                $finals !== [] => self::SETTLED,
                $accepted && ($row->reached_at !== null || $row->moment === PaymentSchedules::ACCEPTED) => self::DUE,
                default => self::WAITING,
            };
            $out[] = [
                'id' => $row->id, 'pct_bp' => $row->pct_bp, 'moment' => $row->moment, 'moment_name' => $row->moment_name, 'due_on' => $row->due_on?->toDateString(),
                'description' => $row->description, 'events' => $row->events, 'amount_cents' => $amounts[$index],
                'status' => $status, 'status_label' => self::STATUSES[$status],
                'invoices' => array_map(static fn (Invoice $invoice): array => [
                    'id' => $invoice->id, 'number' => $invoice->number, 'total_cents' => $invoice->total_cents,
                    'due_date' => $invoice->isDraft() ? null : $invoice->due_date->toDateString(), 'sent' => $invoice->sent_at !== null,
                ], $invoices),
                'can_request' => $accepted && $invoices === [] && $finals === [],
            ];
        }

        return ['schedule' => $quote->payment_schedule, 'method' => $quote->payment_method ?? PaymentSchedules::TRANSFER, 'rows' => $out, 'can_change' => $accepted && $finals === []];
    }

    /**
     * The invoices that bill the quote itself: the final one of the quote or its work order, or those of its sales orders.
     *
     * @param  bool  $credited  count credited ones too
     * @return Builder<Invoice>
     */
    public static function finals(string $quoteId, bool $credited = false): Builder
    {
        return Invoice::query()->where('kind', Invoice::INVOICE)->when(! $credited, static fn (Builder $query): Builder => $query->whereNull('credited_at'))->whereNull('deposit')->where('source', '<>', 'meerwerk')->whereNull('web_order_change_id')
            ->where(static fn (Builder $query): Builder => $query->where('quote_id', $quoteId)->orWhereIn('web_order_id', WebOrder::query()->select('id')->where('quote_id', $quoteId)));
    }

    /**
     * What the customer was asked for this quote so far, credit notes taken off: its own invoices, those of its sales orders,
     * and what an order that is paid up front still asks. Meerwerk and later additions to an order come on top of the quote.
     * Also per VAT rate, incl. VAT, because an instalment is only deducted from an invoice with the same rate.
     *
     * @return array{total: int, rates: array<int, int>}
     */
    public static function asked(string $quoteId): array
    {
        $orders = WebOrder::query()->select('id')->where('quote_id', $quoteId);
        $invoices = Invoice::query()->select(['id', 'total_cents', 'vat_breakdown'])->where('kind', Invoice::INVOICE)->whereNull('credited_at')->where('source', '<>', 'meerwerk')->whereNull('web_order_change_id')
            ->where(static fn ($query) => $query->where('quote_id', $quoteId)->orWhereIn('web_order_id', $orders))->get();
        $credits = Invoice::query()->select(['id', 'total_cents', 'vat_breakdown'])->where('kind', Invoice::CREDIT)->whereIn('credit_of_id', $invoices->pluck('id')->all())->where('status', '<>', Invoice::DRAFT)->get();
        $total = 0;
        $rates = [];
        foreach ([...$invoices->all(), ...$credits->all()] as $invoice) {
            $total += $invoice->total_cents;
            foreach (self::grossByRate($invoice->vat_breakdown['vat'] ?? []) as $rate => $cents) {
                $rates[$rate] = ($rates[$rate] ?? 0) + $cents;
            }
        }
        $prepaid = WebOrder::query()->select(['id', 'total_incl_cents', 'deposit_deduction', 'prices_excl', 'vat_shifted', 'shipping_excl_cents', 'shipping_vat_cents'])
            ->where('quote_id', $quoteId)->where('status', '<>', WebOrder::CANCELLED)->where('payment_method', '<>', WebOrder::ON_ACCOUNT)
            ->whereNotIn('id', Invoice::query()->select('web_order_id')->whereNotNull('web_order_id')->where('kind', Invoice::INVOICE)->whereNull('credited_at'))->get();
        foreach ($prepaid as $order) {
            $kept = $order->deposit_deduction ?? [];
            $total += max(0, $order->total_incl_cents - array_sum($kept));
            foreach (self::orderByRate($order) as $rate => $cents) {
                $rates[$rate] = ($rates[$rate] ?? 0) + max(0, $cents - ($kept[$rate] ?? 0));
            }
        }

        return ['total' => $total, 'rates' => $rates];
    }

    /**
     * The amounts incl. VAT per rate.
     *
     * @param  list<array{rate: int, excl_cents: int, vat_cents: int}>  $vat
     * @return array<int, int>
     */
    public static function grossByRate(array $vat): array
    {
        $gross = [];
        foreach ($vat as $row) {
            $gross[$row['rate']] = ($gross[$row['rate']] ?? 0) + $row['excl_cents'] + $row['vat_cents'];
        }

        return $gross;
    }

    /**
     * @return array<int, int>
     */
    private static function orderByRate(WebOrder $order): array
    {
        $amounts = [];
        foreach (WebOrderLine::query()->select(['vat_rate', 'line_excl_cents', 'line_incl_cents'])->where('web_order_id', $order->id)->get() as $line) {
            $amounts[$line->vat_rate] = ($amounts[$line->vat_rate] ?? 0) + ($order->prices_excl ? $line->line_excl_cents : $line->line_incl_cents);
        }
        if ($order->prices_excl) {
            foreach ($amounts as $rate => $cents) {
                $amounts[$rate] = Money::incl($cents, $rate);
            }
        }
        $shipping = $order->vat_shifted ? 0 : WebOrder::SHIPPING_VAT_RATE;
        $amounts[$shipping] = ($amounts[$shipping] ?? 0) + $order->shipping_excl_cents + $order->shipping_vat_cents;

        return $amounts;
    }

    /**
     * Whether making this instalment invoice final would ask more than the quote, in total or on one VAT rate: its sales
     * order was invoiced while this one was still a draft, and nobody would deduct it any more. Call inside a transaction;
     * it waits for an invoice of the quote that is being made.
     */
    public static function asksTooMuch(Invoice $invoice): bool
    {
        if ($invoice->quote_id === null || ! isset($invoice->deposit['instalment_id'])) {
            return false;
        }
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['quote-deposit:'.$invoice->quote_id]);
        $quote = Quote::query()->select(['id', 'total_cents', 'vat_breakdown'])->whereKey($invoice->quote_id)->first();
        if ($quote === null) {
            return false;
        }
        $asked = self::asked($invoice->quote_id);
        // What someone added to the draft by hand comes on top of the quote.
        $added = max(0, $invoice->total_cents - ($invoice->deposit['amount_cents'] ?? $invoice->total_cents));
        $room = self::grossByRate($quote->vat_breakdown['vat'] ?? []);
        $over = 0;
        foreach (self::grossByRate($invoice->vat_breakdown['vat'] ?? []) as $rate => $cents) {
            $free = max(0, ($room[$rate] ?? 0) - (($asked['rates'][$rate] ?? 0) - $cents));
            $over += max(0, $cents - $free);
        }

        return $over > $added || $quote->total_cents < $asked['total'] - $added;
    }

    /**
     * Whether the job waits for a later last instalment: then finishing the work order makes no final invoice yet. Once
     * that moment came the round does nothing more, so a removed draft must not hold back the final invoice.
     */
    public static function finalWaits(string $quoteId): bool
    {
        $rows = QuoteInstalment::ofQuote($quoteId);
        $last = $rows[count($rows) - 1] ?? null;

        return $last !== null && $last->moment !== PaymentSchedules::DELIVERY && $last->reached_at === null && self::liveInvoices([$last]) === [];
    }

    /**
     * The invoices of these instalments that count (not credited), by id.
     *
     * @param  list<QuoteInstalment>  $rows
     * @return array<string, Invoice>
     */
    public static function liveInvoices(array $rows): array
    {
        $ids = array_values(array_filter(array_map(static fn (QuoteInstalment $row): ?string => $row->invoice_id, $rows)));
        $live = [];
        foreach ($ids === [] ? [] : Invoice::query()->select(['id', 'number', 'status', 'total_cents', 'due_date', 'sent_at', 'deposit'])->whereIn('id', $ids)->whereNull('credited_at')->get() as $invoice) {
            $live[$invoice->id] = $invoice;
        }

        return $live;
    }

    /**
     * The instalment behind each of these invoices, by invoice: its own, or the last one of the plan for the final invoice.
     *
     * @param  list<Invoice>  $invoices
     * @return array<string, QuoteInstalment>
     */
    public static function rowsOf(array $invoices): array
    {
        $candidates = array_values(array_filter($invoices, static fn (Invoice $invoice): bool => $invoice->kind === Invoice::INVOICE && $invoice->source !== 'meerwerk' && $invoice->web_order_change_id === null));
        $orderIds = array_values(array_filter(array_map(static fn (Invoice $invoice): ?string => $invoice->quote_id === null ? $invoice->web_order_id : null, $candidates)));
        $quoteOfOrder = $orderIds === [] ? [] : WebOrder::query()->whereIn('id', $orderIds)->whereNotNull('quote_id')->pluck('quote_id', 'id')->all();
        $quoteOf = [];
        foreach ($candidates as $invoice) {
            $quoteId = $invoice->quote_id ?? $quoteOfOrder[$invoice->web_order_id ?? ''] ?? null;
            if (is_string($quoteId)) {
                $quoteOf[$invoice->id] = $quoteId;
            }
        }
        $byId = [];
        $last = [];
        foreach ($quoteOf === [] ? [] : QuoteInstalment::query()->select(QuoteInstalment::COLUMNS)->whereIn('quote_id', array_unique(array_values($quoteOf)))->orderBy('position')->get() as $row) {
            $byId[$row->id] = $row;
            $last[$row->quote_id] = $row;
        }
        $asked = self::liveInvoices(array_values($last));
        $out = [];
        foreach ($candidates as $invoice) {
            $final = $last[$quoteOf[$invoice->id] ?? ''] ?? null;
            // A last instalment with an invoice of its own leaves the final invoice as the settlement of the job.
            $row = $invoice->deposit !== null ? $byId[$invoice->deposit['instalment_id'] ?? ''] ?? null : ($final !== null && ! isset($asked[$final->invoice_id ?? '']) ? $final : null);
            if ($row !== null) {
                $out[$invoice->id] = $row;
            }
        }

        return $out;
    }

    /**
     * @param  non-empty-list<Invoice>  $invoices
     */
    private static function statusOf(array $invoices): string
    {
        return match (true) {
            array_all($invoices, static fn (Invoice $invoice): bool => $invoice->status === Invoice::PAID) => self::PAID,
            array_any($invoices, static fn (Invoice $invoice): bool => $invoice->isDraft()) => self::PREPARED,
            default => self::REQUESTED,
        };
    }

    /**
     * Checks the instalments and gives the name of every moment. A moment that was removed from the settings stays usable on
     * a quote that already has it.
     *
     * @param  list<Row>  $rows
     * @param  list<QuoteInstalment>  $stored
     * @return array<string, string>
     *
     * @throws QuoteRefused
     */
    private function checked(array $rows, array $stored): array
    {
        if ($rows !== [] && PaymentSchedules::sum($rows) !== Money::WHOLE_BP) {
            throw QuoteRefused::text('instalments_total', status: 422, field: 'payment_plan.rows');
        }
        $names = [];
        foreach ($stored as $row) {
            $names[$row->moment] = $row->moment_name;
        }
        $known = [];
        foreach ($rows as $index => $row) {
            $name = $this->schedules->momentName($row['moment']) ?? $names[$row['moment']] ?? null;
            if ($name === null || $row['pct_bp'] < 1) {
                throw QuoteRefused::text($name === null ? 'unknown_moment' : 'instalments_total', status: 422, field: 'payment_plan.rows.'.$index.'.moment');
            }
            $known[$row['moment']] = $name;
        }

        return $known;
    }

    /**
     * @param  Row  $row
     * @return array<string, mixed>
     */
    private static function columns(array $row, string $name): array
    {
        return [
            'pct_bp' => $row['pct_bp'], 'moment' => $row['moment'], 'moment_name' => $name, 'due_on' => $row['due_on'] === null ? null : CarbonImmutable::parse($row['due_on']),
            'description' => $row['description'], 'events' => $row['events'],
        ];
    }

    /**
     * @param  Plan|null  $plan
     */
    private function storeHead(Quote $quote, ?array $plan): void
    {
        $quote->forceFill([
            'payment_schedule' => $plan['schedule'] ?? null,
            'payment_method' => $plan === null ? null : ($plan['method'] === PaymentSchedules::ONLINE ? PaymentSchedules::ONLINE : PaymentSchedules::TRANSFER),
        ])->save();
    }
}
