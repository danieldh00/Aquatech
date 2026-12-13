<?php

namespace App\Domains\Webshop\Orders;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A new web order was placed (online or on account); dispatched once, after the commit. The purchasing side prepares
 * supplier orders here (Melding: TAK-0022, ADR 0128).
 */
final class WebOrderPlaced
{
    use Dispatchable;

    public function __construct(public readonly string $orderId) {}
}
