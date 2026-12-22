<?php

namespace App\Domains\Invoices;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** The deposit invoice of a quote was paid (Melding: TAK-0371); dispatched after the commit. */
final class QuoteDepositPaid implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly string $quoteId) {}
}
