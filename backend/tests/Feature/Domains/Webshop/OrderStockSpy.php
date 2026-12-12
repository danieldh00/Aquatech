<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\WebOrder;

/**
 * An OrderStock for tests: remembers what was reserved and how often stock was freed.
 */
final class OrderStockSpy implements OrderStock
{
    /** @var list<list<array{article_id: string, qty: int}>> */
    public array $reserved = [];

    public int $released = 0;

    public function reserve(WebOrder $order, array $lines): void
    {
        $this->reserved[] = $lines;
    }

    public function release(WebOrder $order): void
    {
        $this->released++;
    }
}
