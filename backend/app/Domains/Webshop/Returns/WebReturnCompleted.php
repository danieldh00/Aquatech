<?php

namespace App\Domains\Webshop\Returns;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A return is completed (ADR 0057); dispatched once, after the commit. The domain Facturen listens here for the credit
 * invoice of the approved lines; the webshop itself does not credit.
 */
final class WebReturnCompleted
{
    use Dispatchable;

    public function __construct(public readonly string $returnId, public readonly string $orderId) {}
}
