<?php

namespace App\Domains\Quotes;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A customer declined a quote through the link or the portal. Dispatched after the commit; the company is told by mail
 * (`QuoteDecisionNotifier`). A refusal by staff is a status change and does not send this.
 */
final class QuoteDeclined
{
    use Dispatchable;

    public function __construct(public readonly string $quoteId) {}
}
