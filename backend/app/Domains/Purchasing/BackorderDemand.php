<?php

namespace App\Domains\Purchasing;

use App\Domains\Orderpick\OrderBackorderDemand;
use Illuminate\Container\Attributes\Bind;

/**
 * What Purchasing needs from the open orders (TAK-0023): the pieces of customer orders that are still to be shipped
 * after a pick, or that were taken with too little stock, per article, with the order numbers. Answered by the domain Orderpick; tests bind a fake.
 */
#[Bind(OrderBackorderDemand::class)]
interface BackorderDemand
{
    /**
     * Open backorder per article id: base units (ten-thousandths, like Quantity), how much of it those orders
     * have reserved and the numbers of the orders.
     *
     * @return array<string, array{units: int, reserved: int, orders: list<string>}>
     */
    public function perArticle(): array;
}
