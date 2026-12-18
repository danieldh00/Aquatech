<?php

namespace App\Domains\Quotes\Listeners;

use App\Domains\Quotes\QuoteDecisionNotifier;
use App\Domains\Quotes\QuoteDeclined;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Mails about a customer's answer on a quote (see QuoteDecisionNotifier). Queued, so the answer returns at once.
 */
final class NotifyOnQuoteDeclined implements ShouldQueue
{
    public int $tries = 3;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    public function __construct(private readonly QuoteDecisionNotifier $notifier) {}

    public function handle(QuoteDeclined $event): void
    {
        $this->notifier->declined($event->quoteId);
    }
}
