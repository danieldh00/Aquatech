<?php

namespace App\Domains\Orderpick;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A shipment of a webshop order was made, complete or partial; dispatched after the commit. The invoice of an order on
 * account listens here: it is invoiced per shipment, only for what was delivered (TAK-0045).
 */
final class ShipmentCreated
{
    use Dispatchable;

    public function __construct(public readonly string $orderId) {}
}
