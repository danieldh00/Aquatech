<?php

namespace App\Domains\Purchasing;

use App\Domains\Webshop\Orders\WaitingOrderTurns;
use Illuminate\Container\Attributes\Bind;

/**
 * The customer orders that wait for goods (Melding: TAK-0543). The domain Webshop owns those orders and implements this
 * interface.
 */
#[Bind(WaitingOrderTurns::class)]
interface WaitingOrders
{
    /**
     * Gives received goods to the orders that wait for them, oldest first, and returns the orders that can go now because
     * of it. Call it after the receipt is booked and committed.
     *
     * @param  array<string, string>  $received  article id => quantity in the base unit, as decimal text
     * @param  string|null  $firstOrderId  the customer order these goods were bought for: it goes before the older ones
     * @return list<array{id: string, number: string}>
     */
    public function serve(array $received, ?string $firstOrderId = null): array;
}
