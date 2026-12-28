<?php

namespace App\Domains\Webshop\Orders;

/**
 * OrderStock that reserves and frees nothing, for tests about pricing and payment (ADR 0032).
 */
final class NoOrderStock implements OrderStock
{
    public function reserve(WebOrder $order, array $lines): void {}

    public function lock(): void {}

    public function reserveAvailable(WebOrder $order, array $lines): array
    {
        return [];
    }

    public function topUp(WebOrder $order, array $open, ?array $articleIds): bool
    {
        return false;
    }

    public function completedBy(array $open, array $served, array $received): array
    {
        return [];
    }

    public function issueFractions(WebOrder $order, array $lines): void {}

    public function returnFractions(WebOrder $order): void {}

    public function issuedFractions(array $orderNumbers): array
    {
        return [];
    }

    public function release(WebOrder $order): void {}
}
