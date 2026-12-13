<?php

namespace App\Domains\Webshop\Orders;

/**
 * OrderStock that reserves and frees nothing, for tests about pricing and payment (ADR 0032).
 */
final class NoOrderStock implements OrderStock
{
    public function reserve(WebOrder $order, array $lines): void {}

    public function reserveAvailable(WebOrder $order, array $lines): array
    {
        return [];
    }

    public function release(WebOrder $order): void {}
}
