<?php

namespace App\Domains\Webshop\OnAccount;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceLine;
use App\Domains\Invoices\QuoteDeposits;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\WorkOrders\WorkOrder;
use App\Support\Money;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who may order on account (ADR 0173, Melding: TAK-0371): nobody, unless an administrator switched it on for the
 * customer (customer card). Even then the customer pays up front while an invoice is overdue, or when the open invoices,
 * the orders on account that are not invoiced yet and this order together pass the maximum of the customer. Every way to
 * an order asks here: the shop, a sales order entered by hand and an accepted quote.
 *
 * @phpstan-type Decision array{allowed: bool, reason: string|null}
 * @phpstan-type Terms array{allowed: bool, limit_cents: int|null}
 */
final class OnAccount
{
    /** Not switched on for this customer (or no customer at all). */
    public const string NOT_ENABLED = 'not_enabled';

    public const string OVERDUE = 'overdue';

    public const string LIMIT = 'limit';

    public function __construct(private readonly Tenancy $tenancy, private readonly QuoteDeposits $deposits) {}

    /**
     * Locks the customer until the commit. Always before the stock (OrderStock::lock): the checkout takes them in this order,
     * and the other way around two requests of one customer could wait for each other for ever.
     */
    public function lock(string $customerId): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['on-account:'.$this->tenancy->id().':'.$customerId]);
    }

    /**
     * Whether an order of this amount may go on account. Inside a transaction the customer is locked until the commit, so
     * two orders at the same moment never pass the maximum together.
     *
     * @param  string|null  $quoteId  the quote the order is made from: its open deposit is paid or counts as an invoice already
     * @return Decision
     */
    public function decide(?string $customerId, int $orderCents, ?string $quoteId = null): array
    {
        $terms = $customerId === null ? null : $this->terms($customerId);
        if ($customerId === null || $terms === null || ! $terms['allowed']) {
            return ['allowed' => false, 'reason' => self::NOT_ENABLED];
        }
        if (DB::transactionLevel() > 0) {
            $this->lock($customerId);
        }
        $open = $this->openInvoices($customerId);
        if ($open['overdue']) {
            return ['allowed' => false, 'reason' => self::OVERDUE];
        }
        if ($terms['limit_cents'] !== null && $terms['limit_cents'] < $open['cents'] + $this->notInvoiced($customerId, $orderCents, $quoteId) + $this->additionsNotInvoiced($customerId)) {
            return ['allowed' => false, 'reason' => self::LIMIT];
        }

        return ['allowed' => true, 'reason' => null];
    }

    /**
     * The setting on the customer card, or null for an unknown customer.
     *
     * @return Terms|null
     */
    public function terms(string $customerId): ?array
    {
        $row = DB::table('customers')->where('tenant_id', $this->tenancy->id())->where('id', $customerId)->first(['on_account_allowed', 'on_account_limit_cents']);
        if ($row === null) {
            return null;
        }

        return ['allowed' => (bool) $row->on_account_allowed, 'limit_cents' => is_numeric($row->on_account_limit_cents) ? (int) $row->on_account_limit_cents : null];
    }

    public function save(string $customerId, bool $allowed, ?int $limitCents): void
    {
        DB::table('customers')->where('tenant_id', $this->tenancy->id())->where('id', $customerId)
            ->update(['on_account_allowed' => $allowed, 'on_account_limit_cents' => $limitCents, 'updated_at' => now()]);
    }

    /**
     * What the customer owes now and whether an invoice is overdue, for the customer card.
     *
     * @return array{open_cents: int, overdue: bool}
     */
    public function position(string $customerId): array
    {
        $open = $this->openInvoices($customerId);

        return ['open_cents' => $open['cents'] + $this->notInvoiced($customerId) + $this->additionsNotInvoiced($customerId), 'overdue' => $open['overdue']];
    }

    /**
     * The final invoices that are not paid, minus what was credited on them.
     *
     * @return array{cents: int, overdue: bool}
     */
    private function openInvoices(string $customerId): array
    {
        $invoices = Invoice::query()->select(['id', 'total_cents', 'due_date'])->where('customer_id', $customerId)
            ->where('kind', Invoice::INVOICE)->where('status', Invoice::FINAL)->whereNull('credited_at')->get();
        if ($invoices->isEmpty()) {
            return ['cents' => 0, 'overdue' => false];
        }
        // A credit note has a negative total.
        $credits = Invoice::query()->whereIn('credit_of_id', $invoices->pluck('id')->all())->where('status', '!=', Invoice::DRAFT)
            ->groupBy('credit_of_id')->selectRaw('credit_of_id, sum(total_cents) as cents')->toBase()->pluck('cents', 'credit_of_id')->all();
        $today = CarbonImmutable::now('Europe/Amsterdam')->toDateString();
        $cents = 0;
        $overdue = false;
        foreach ($invoices as $invoice) {
            $credited = $credits[$invoice->id] ?? 0;
            $left = $invoice->total_cents + (is_numeric($credited) ? (int) $credited : 0);
            if ($left <= 0) {
                continue;
            }
            $cents += $left;
            $overdue = $overdue || $invoice->due_date->toDateString() < $today;
        }

        return ['cents' => $cents, 'overdue' => $overdue];
    }

    /**
     * What is ordered on account but not on a final invoice yet. A deposit of the quote that is still to be deducted
     * already counts as an invoice, so it comes off. An order that was handed to a work order counts until the work order
     * has a final invoice of its own (Melding: TAK-0387).
     *
     * @param  int  $newCents  an order that is about to be made, counted with the others: together the orders of one quote
     *                         use its deposit once (Melding: TAK-0444)
     * @param  string|null  $newQuoteId  the quote of that order
     */
    private function notInvoiced(string $customerId, int $newCents = 0, ?string $newQuoteId = null): int
    {
        $orders = WebOrder::query()->select(['id', 'total_incl_cents', 'quote_id'])->where('customer_id', $customerId)
            ->where('payment_method', WebOrder::ON_ACCOUNT)->whereIn('status', [WebOrder::NEW, WebOrder::WORK_ORDER, WebOrder::SHIPPED])
            ->whereNotIn('id', WorkOrder::query()->select('web_order_id')->whereNotNull('web_order_id')->whereNull('deleted_at')
                ->whereIn('id', Invoice::query()->select('work_order_id')->whereNotNull('work_order_id')->where('kind', Invoice::INVOICE)->where('status', '!=', Invoice::DRAFT)->whereNull('credited_at')))
            ->whereNull('paid_at')->whereNull('archived_at')->get();
        $invoiced = [];
        $invoices = Invoice::query()->select(['id', 'web_order_id', 'total_cents', 'prices_incl'])->whereIn('web_order_id', $orders->pluck('id')->all())
            ->where('kind', Invoice::INVOICE)->where('status', '!=', Invoice::DRAFT)->get()->keyBy('id');
        foreach ($invoices as $invoice) {
            $invoiced[(string) $invoice->web_order_id] = ($invoiced[(string) $invoice->web_order_id] ?? 0) + $invoice->total_cents;
        }
        foreach ($invoices->isEmpty() ? [] : InvoiceLine::query()->select(['invoice_id', 'amount_cents', 'vat_rate'])->whereIn('invoice_id', $invoices->keys()->all())->where('is_deposit', true)->get() as $line) {
            $invoice = $invoices->get($line->invoice_id);
            if ($invoice !== null) {
                $invoiced[(string) $invoice->web_order_id] += $invoice->prices_incl ? -$line->amount_cents : Money::incl(-$line->amount_cents, $line->vat_rate);
            }
        }
        $left = $newCents;
        $perQuote = $newQuoteId === null ? [] : [$newQuoteId => $newCents];
        foreach ($orders as $order) {
            $open = max(0, $order->total_incl_cents - ($invoiced[$order->id] ?? 0));
            $left += $open;
            if ($order->quote_id !== null) {
                $perQuote[$order->quote_id] = ($perQuote[$order->quote_id] ?? 0) + $open;
            }
        }
        foreach ($perQuote as $quoteId => $open) {
            $left -= min($open, $this->openDeposit((string) $quoteId));
        }

        return $left;
    }

    /**
     * What was added to a paid order afterwards (OrderEditor) and is not on a final invoice yet. An addition from before
     * the invoice of the order itself is on that invoice.
     */
    private function additionsNotInvoiced(string $customerId): int
    {
        $sum = DB::table('web_order_changes as change')->join('web_orders as o', 'o.id', '=', 'change.web_order_id')
            ->where('o.tenant_id', $this->tenancy->id())->where('o.customer_id', $customerId)->whereNotNull('o.paid_at')->whereNull('o.archived_at')
            ->where('o.status', '!=', WebOrder::CANCELLED)
            ->whereColumn('change.created_at', '>=', 'o.paid_at')->whereColumn('change.total_after_cents', '>', 'change.total_before_cents')
            ->whereNotExists(static fn (Builder $query) => $query->from('invoices as i')->selectRaw('1')->whereColumn('i.web_order_change_id', 'change.id')
                ->where('i.kind', Invoice::INVOICE)->where('i.status', '!=', Invoice::DRAFT))
            ->whereNotExists(static fn (Builder $query) => $query->from('invoices as i')->selectRaw('1')->whereColumn('i.web_order_id', 'o.id')
                ->where('i.kind', Invoice::INVOICE)->whereNull('i.web_order_change_id')->whereColumn('i.created_at', '>', 'change.created_at'))
            ->sum(DB::raw('change.total_after_cents - change.total_before_cents'));

        return (int) $sum;
    }

    private function openDeposit(string $quoteId): int
    {
        return array_sum(array_column($this->deposits->open($quoteId), 'gross_cents'));
    }
}
