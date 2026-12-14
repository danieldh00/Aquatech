<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderBackorders;
use App\Domains\Webshop\Orders\OrderData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One order for the shop, only for its own customer or with its guest token; anything else is 404.
 */
final class ShowShopOrderController
{
    public function __invoke(Request $request, string $order, OrderBackorders $backorders): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null || ! OrderAccess::allows($found, $request)) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'order_not_found'], 404);
        }

        return new JsonResponse(['order' => [...OrderData::full($found, $found->lines), 'fulfilment' => $backorders->forOrder($found)]]);
    }
}
