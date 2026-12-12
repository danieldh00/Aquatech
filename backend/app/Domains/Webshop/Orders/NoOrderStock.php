<?php

namespace App\Domains\Webshop\Orders;

/**
 * Default of OrderStock until the domain Voorraad binds its reservations: nothing is reserved or freed.
 */
final class NoOrderStock implements OrderStock
{
    public function reserve(WebOrder $order, array $lines): void {}

    public function release(WebOrder $order): void {}
}
