<?php

namespace App\Domains\Webshop\Orders;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Lines were added to an order that was already paid (TAK-0041); dispatched once, after the commit. Invoices listens
 * and makes the additional invoice for exactly the lines of that change.
 */
final class WebOrderSupplemented
{
    use Dispatchable;

    public function __construct(public readonly string $orderId, public readonly string $changeId) {}
}
