<?php

namespace App\Domains\Webshop\Listeners;

use App\Domains\Invoices\QuoteDepositPaid;
use App\Domains\Webshop\Orders\OrderPayments;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * The deposit of a quote was paid: its prepaid orders that the deposit covers completely can be picked now
 * (ADR 0173, Melding: TAK-0371). Queued and safe to repeat.
 */
final class SettleOrdersCoveredByDeposit implements ShouldQueue
{
    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(private readonly OrderPayments $payments) {}

    public function handle(QuoteDepositPaid $event): void
    {
        $this->payments->settleQuote($event->quoteId);
    }
}
