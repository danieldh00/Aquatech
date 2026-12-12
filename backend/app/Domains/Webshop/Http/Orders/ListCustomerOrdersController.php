<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\WebOrder;
use Illuminate\Http\JsonResponse;

/**
 * The orders of one customer for "Mijn bestellingen" in the shop, newest first, at most 100.
 */
final class ListCustomerOrdersController
{
    public function __invoke(string $customer): JsonResponse
    {
        $orders = WebOrder::query()
            ->select(WebOrder::LIST_COLUMNS)
            ->where('customer_id', $customer)
            ->orderByDesc('created_at')
            ->orderByDesc('number')
            ->limit(100)
            ->get();

        return new JsonResponse(['data' => $orders->map(fn (WebOrder $order) => OrderData::summary($order))->values()]);
    }
}
