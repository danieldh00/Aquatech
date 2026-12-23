<?php

namespace App\Domains\WorkOrders\Listeners;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\QuoteAccepted;
use App\Domains\Quotes\QuoteOrderConverter;
use App\Domains\Settings\Modules;
use App\Domains\WorkOrders\QuoteSource;
use App\Domains\WorkOrders\QuoteWorkOrders;
use App\Domains\WorkOrders\WorkOrderBook;
use App\Domains\WorkOrders\WorkOrderRefused;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * An accepted quote gets one work order, open and not yet planned, owned by the owner of the quote (ADR 0080, module
 * werkorder-automatisch). Never a second one: an existing work order of the quote, or a quote that is no longer
 * accepted, leaves things as they are. Queued, so the acceptance answers at once and a failure never undoes it.
 */
final class WorkOrderOnAcceptance implements ShouldQueue
{
    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(
        private readonly QuoteSource $quotes,
        private readonly WorkOrderBook $book,
        private readonly QuoteWorkOrders $workOrders,
        private readonly Modules $modules,
        private readonly AuditLog $audit,
        private readonly QuoteOrderConverter $orders,
    ) {}

    public function handle(QuoteAccepted $event): void
    {
        // An acceptance that makes a sales order by itself hands the work order to OrderOnQuoteAccepted, which makes it
        // after the order step so the material is never reserved twice or dropped when the order fails.
        if ($event->actorId === null && $this->orders->appliesAutomatically($event->quoteId) && $this->modules->isOn('verkooporder-automatisch')) {
            return;
        }
        $this->create($event->quoteId, $event->actorId, false);
    }

    /**
     * Makes the work order of an accepted quote. With $labourOnly the material is left out (it is on the sales order
     * then) and a quote without labour gets no work order.
     */
    public function create(string $quoteId, ?string $actorId, bool $labourOnly): void
    {
        if (! $this->modules->isOn('werkorder-automatisch')) {
            return;
        }
        // Also a cancelled one: only a person makes another work order of the same quote.
        $quote = $this->workOrders->exists($quoteId) ? null : $this->quotes->forWorkOrder($quoteId);
        if ($quote === null) {
            return;
        }
        if ($labourOnly) {
            $quote['lines'] = array_values(array_filter($quote['lines'], static fn (array $line): bool => in_array($line['section'], ['arbeid', 'post'], true)));
            if ($quote['lines'] === []) {
                return;
            }
        }
        $actor = $actorId === null ? null : User::query()->select(['id', 'name', 'email', 'role_id', 'right_changes'])->whereKey($actorId)->first();
        try {
            $workOrder = $this->book->fromQuote($quote, [], $actor, $quote['owner_id']);
        } catch (WorkOrderRefused $refused) {
            // has_work_order or not_accepted: nothing to do, the acceptance stays.
            return;
        }
        $this->audit->record('werkorder_automatisch_aangemaakt', $actor?->id, ['werkorder' => $workOrder->number, 'offerte' => $workOrder->quote_number]);
    }
}
