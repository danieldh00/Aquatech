<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\CustomerOrderPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The orders of one customer for "Mijn bestellingen" in the shop, newest first, a page at a time (ADR 0080).
 */
final class ListCustomerOrdersController
{
    public function __invoke(string $customer, Request $request): JsonResponse
    {
        return CustomerOrderPage::respond($customer, $request);
    }
}
