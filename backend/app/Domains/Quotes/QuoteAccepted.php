<?php

namespace App\Domains\Quotes;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A quote was accepted (by the customer through the link or by staff). Dispatched after the commit; listeners make the
 * deposit invoice (QuoteInvoicer) and, later, the work order (golf 4, werkorders).
 */
final class QuoteAccepted
{
    use Dispatchable;

    public function __construct(public readonly string $quoteId, public readonly ?string $actorId) {}
}
