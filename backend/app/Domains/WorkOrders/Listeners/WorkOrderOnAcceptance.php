<?php

namespace App\Domains\WorkOrders\Listeners;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\QuoteAccepted;
use App\Domains\Quotes\QuoteOrderConverter;
use App\Domains\Settings\Modules;
use App\Domains\WorkOrders\QuoteSource;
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

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(
        private readonly QuoteSource $quotes,
        private readonly WorkOrderBook $book,
        private readonly Modules $modules,
        private readonly AuditLog $audit,
        private readonly QuoteOrderConverter $orders,
    ) {}

    public function handle(QuoteAccepted $event): void
    {
        if (! $this->modules->isOn('werkorder-automatisch')) {
            return;
        }
        $quote = $this->quotes->forWorkOrder($event->quoteId);
        if ($quote === null) {
            return;
        }
        // When the acceptance also makes a sales order (OrderOnQuoteAccepted), that order carries the material and its
        // stock reservation; the work order then holds the labour only, and a quote without labour gets none.
        if ($event->actorId === null && $this->modules->isOn('verkooporder-automatisch') && $this->orders->appliesAutomatically($event->quoteId)) {
            $quote['lines'] = array_values(array_filter($quote['lines'], static fn (array $line): bool => $line['section'] === 'arbeid'));
            if ($quote['lines'] === []) {
                return;
            }
        }
        $actor = $event->actorId === null ? null : User::query()->select(['id', 'name', 'email', 'role_id'])->whereKey($event->actorId)->first();
        try {
            $workOrder = $this->book->fromQuote($quote, [], $actor, $quote['owner_id']);
        } catch (WorkOrderRefused $refused) {
            // has_work_order or not_accepted: nothing to do, the acceptance stays.
            return;
        }
        $this->audit->record('werkorder_automatisch_aangemaakt', $actor?->id, ['werkorder' => $workOrder->number, 'offerte' => $workOrder->quote_number]);
    }
}
