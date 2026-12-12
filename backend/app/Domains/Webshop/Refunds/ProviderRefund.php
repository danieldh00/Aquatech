<?php

namespace App\Domains\Webshop\Refunds;

/**
 * A refund as the provider reports it, with the words of Mollie (queued, pending, processing, refunded, failed,
 * canceled).
 */
final readonly class ProviderRefund
{
    public function __construct(public string $id, public string $status, public int $amountCents) {}

    /** The status of the refund row for this provider status. */
    public function rowStatus(): string
    {
        return match ($this->status) {
            'refunded' => WebOrderRefund::REFUNDED,
            'failed', 'canceled' => WebOrderRefund::FAILED,
            default => WebOrderRefund::PROCESSING,
        };
    }
}
