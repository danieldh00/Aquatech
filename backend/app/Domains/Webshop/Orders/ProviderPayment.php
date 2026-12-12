<?php

namespace App\Domains\Webshop\Orders;

/**
 * A payment as the provider reports it. The status uses the words of Mollie (open, pending, authorized, paid,
 * canceled, expired, failed).
 */
final readonly class ProviderPayment
{
    public function __construct(
        public string $id,
        public string $status,
        public int $amountCents,
        public ?string $checkoutUrl,
        public ?string $orderId,
    ) {}
}
