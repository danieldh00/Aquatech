<?php

namespace App\Domains\Quotes\Listeners;

use App\Domains\Quotes\QuoteAccepted;
use App\Domains\Quotes\QuoteDecisionNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Mails about a customer's answer on a quote (see QuoteDecisionNotifier). Queued, so the answer returns at once.
 */
final class NotifyOnQuoteAccepted implements ShouldQueue
{
    public int $tries = 3;

    public function __construct(private readonly QuoteDecisionNotifier $notifier) {}

    public function handle(QuoteAccepted $event): void
    {
        // Staff set the status themselves: only the customer's own answer is mailed.
        if ($event->actorId !== null) {
            return;
        }
        $this->notifier->accepted($event->quoteId);
    }
}
