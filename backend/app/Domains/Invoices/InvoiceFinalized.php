<?php

namespace App\Domains\Invoices;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An invoice became final (ADR 0050); dispatched after the commit. Visma listens here to send it on.
 */
final class InvoiceFinalized implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly string $invoiceId) {}
}
