<?php

namespace App\Domains\Quotes\Listeners;

use App\Domains\Quotes\Instalments\InstalmentInvoicer;
use App\Domains\Quotes\QuoteAccepted;
use App\Domains\Quotes\QuoteInvoicer;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * An accepted quote with a deposit gets its deposit invoice, final and mailed (ADR 0070); one with payment moments the
 * instalments due at the acceptance (ADR 0176). Queued, so the customer's
 * acceptance answers at once; a failure is retried and never undoes the acceptance.
 */
final class DepositInvoiceOnAcceptance implements ShouldQueue
{
    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(private readonly QuoteInvoicer $invoicer, private readonly InstalmentInvoicer $instalments) {}

    public function handle(QuoteAccepted $event): void
    {
        $actor = $event->actorId === null ? null : User::query()->select(['id', 'name', 'email', 'role_id', 'right_changes'])->whereKey($event->actorId)->first();
        $this->invoicer->afterAccepted($event->quoteId, $actor);
        $this->instalments->accepted($event->quoteId, $actor);
    }
}
