<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\WebOrder;
use RuntimeException;

/**
 * An OrderStock for tests: remembers what was reserved and how often stock was freed.
 */
final class OrderStockSpy implements OrderStock
{
    /** @var list<list<array{article_id: string, qty: int}>> */
    public array $reserved = [];

    public int $released = 0;

    /** When true, reserving throws, as the stock domain does when there is not enough stock. */
    public bool $failReserve = false;

    public function reserve(WebOrder $order, array $lines): void
    {
        if ($this->failReserve) {
            throw new RuntimeException('Not enough stock.');
        }
        $this->reserved[] = $lines;
    }

    public function lock(): void {}

    public function reserveAvailable(WebOrder $order, array $lines): array
    {
        $this->reserved[] = $lines;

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

    public function release(WebOrder $order): void
    {
        $this->released++;
    }
}
