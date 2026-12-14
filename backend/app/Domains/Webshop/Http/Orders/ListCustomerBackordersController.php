<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderBackorders;
use Illuminate\Http\JsonResponse;

/**
 * The open backorder lines over all orders of one customer, for "Openstaande backorders" in Mijn account (TAK-0046).
 */
final class ListCustomerBackordersController
{
    public function __invoke(string $customer, OrderBackorders $backorders): JsonResponse
    {
        return new JsonResponse(['data' => $backorders->openLinesOf($customer)], 200, ['Cache-Control' => 'no-store']);
    }
}
