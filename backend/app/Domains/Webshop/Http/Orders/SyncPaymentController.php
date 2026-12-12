<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderPayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The visitor came back from the payment page: ask the provider and give the pay status.
 */
final class SyncPaymentController
{
    public function __invoke(Request $request, OrderPayments $payments, string $order): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null || ! OrderAccess::allows($found, $request)) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'order_not_found'], 404);
        }

        return new JsonResponse(['pay_status' => $payments->sync($found)]);
    }
}
