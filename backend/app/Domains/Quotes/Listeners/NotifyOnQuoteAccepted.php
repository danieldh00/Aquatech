<?php

namespace App\Domains\Quotes\Listeners;

use App\Domains\Quotes\QuoteAccepted;
use App\Domains\Quotes\QuoteDecisionNotifier;
use App\Domains\Quotes\QuoteOrderConverter;
use App\Domains\Settings\Modules;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Mails about a customer's answer on a quote (see QuoteDecisionNotifier). Queued, so the answer returns at once.
 */
final class NotifyOnQuoteAccepted implements ShouldQueue
{
    public int $tries = 3;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    public function __construct(
        private readonly QuoteDecisionNotifier $notifier,
        private readonly Modules $modules,
        private readonly QuoteOrderConverter $converter,
    ) {}

    public function handle(QuoteAccepted $event): void
    {
        // Staff set the status themselves: only the customer's own answer is mailed.
        if ($event->actorId !== null) {
            return;
        }
        // An acceptance that makes an order by itself sends its own combined mail (OrderOnQuoteAccepted).
        if ($this->modules->isOn('verkooporder-automatisch') && $this->converter->appliesAutomatically($event->quoteId)) {
            return;
        }
        $this->notifier->accepted($event->quoteId);
    }
}
