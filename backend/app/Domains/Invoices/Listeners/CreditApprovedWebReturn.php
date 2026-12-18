<?php

namespace App\Domains\Invoices\Listeners;

use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\WebReturnCreditor;
use App\Domains\Webshop\Returns\WebReturnApproved;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * With the setting "creditfactuur van een retour direct bij goedkeuren" on, the credit note is made when the return is
 * approved instead of when it is completed (as in the old app). The same credit note is found again at the completion.
 */
final class CreditApprovedWebReturn implements ShouldQueue
{
    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(private readonly WebReturnCreditor $creditor, private readonly InvoiceSettings $settings) {}

    public function handle(WebReturnApproved $event): void
    {
        if ($this->settings->get()['web_credit_on_approval']) {
            $this->creditor->credit($event->returnId);
        }
    }
}
