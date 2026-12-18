<?php

namespace App\Domains\Invoices\Listeners;

use App\Domains\Invoices\WebReturnCreditor;
use App\Domains\Webshop\Returns\ReturnMails;
use App\Domains\Webshop\Returns\WebReturnCompleted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Throwable;

/**
 * A completed webshop return gets its credit note (ADR 0052), then the customer gets the completion mail, which names
 * that credit note ("Je creditnota … is aangemaakt", as the old shop). Queued, so completing the return never waits on
 * it; a failure is retried, and when crediting keeps failing the mail still goes, without the number.
 */
final class CreditCompletedWebReturn implements ShouldQueue
{
    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(private readonly WebReturnCreditor $creditor, private readonly ReturnMails $mails) {}

    public function handle(WebReturnCompleted $event): void
    {
        $this->creditor->credit($event->returnId);
        $this->mails->send($event->returnId);
    }

    /** All tries failed: the customer still hears that the return is completed. */
    public function failed(WebReturnCompleted $event, Throwable $exception): void
    {
        $this->mails->send($event->returnId);
    }
}
