<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderSlips;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/shop/orders/{order}/packing-slip: stores or replaces the customer's own packing slip of a dropshipping
 * order (ADR 0093), only for its own customer; anything else is 404. 409 when the order is no dropshipping order or
 * is already being handled, 422 when the PDF is refused.
 */
final class StoreOrderSlipController
{
    public function __invoke(StoreOrderSlipRequest $request, string $order, OrderSlips $slips): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null || $found->customer_id === null || ! OrderAccess::allows($found, $request)) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'order_not_found'], 404);
        }
        $slip = $slips->store($found, $request->pdf(), $request->integer('pages'));

        return new JsonResponse(['slip' => ['name' => $slip->name, 'pages' => $slip->pages]]);
    }
}
