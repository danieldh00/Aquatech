<?php

namespace App\Domains\Webshop\Orders;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * An online order was paid; dispatched once, after the commit. Invoices (golf 3) and the confirmation mail listen here.
 */
final class WebOrderPaid
{
    use Dispatchable;

    public function __construct(public readonly string $orderId) {}
}
