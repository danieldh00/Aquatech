<?php

namespace App\Domains\Orderpick;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A webshop order is completely shipped; dispatched once, after the commit. The shipping mail and the invoice
 * (golf 3) listen here.
 */
final class OrderShipped
{
    use Dispatchable;

    public function __construct(public readonly string $orderId) {}
}
