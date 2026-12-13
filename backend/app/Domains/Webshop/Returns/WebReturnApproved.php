<?php

namespace App\Domains\Webshop\Returns;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A return is approved, all or in part (ADR 0057); dispatched once, after the commit. The domain Facturen listens here
 * when the setting "creditfactuur bij goedkeuren" is on; otherwise the credit note waits for the completion.
 */
final class WebReturnApproved
{
    use Dispatchable;

    public function __construct(public readonly string $returnId, public readonly string $orderId) {}
}
