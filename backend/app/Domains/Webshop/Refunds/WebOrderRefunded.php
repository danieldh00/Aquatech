<?php

namespace App\Domains\Webshop\Refunds;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Money of a webshop order went back to the customer (ADR 0058); dispatched once per refund, when the provider reports
 * it refunded. `returnId` is set when the refund belongs to a return.
 */
final class WebOrderRefunded
{
    use Dispatchable;

    public function __construct(
        public readonly string $refundId,
        public readonly string $orderId,
        public readonly ?string $returnId,
        public readonly int $amountCents,
    ) {}
}
