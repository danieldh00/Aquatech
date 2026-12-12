<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderSlips;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DELETE /api/shop/orders/{order}/packing-slip: removes the customer's own packing slip while the order is new and the
 * slip was not printed (ADR 0093). 404 without access or without a slip.
 */
final class DeleteOrderSlipController
{
    public function __invoke(Request $request, string $order, OrderSlips $slips): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null || $found->customer_id === null || ! OrderAccess::allows($found, $request)) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'order_not_found'], 404);
        }
        if (! $slips->remove($found)) {
            return new JsonResponse(['message' => __('webshop.slip_not_found'), 'code' => 'slip_not_found'], 404);
        }

        return new JsonResponse(['removed' => true]);
    }
}
