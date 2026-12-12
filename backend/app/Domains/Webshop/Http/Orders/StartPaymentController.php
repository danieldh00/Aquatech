<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderPayments;
use Illuminate\Http\JsonResponse;

/**
 * Starts the online payment of an order and gives the payment page; the shop sends the visitor there. The return
 * address and webhook come from the web address of the shop in the settings, never from the request.
 */
final class StartPaymentController
{
    public function __invoke(StartPaymentRequest $request, OrderPayments $payments, string $order): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null || ! OrderAccess::allows($found, $request)) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'order_not_found'], 404);
        }

        return new JsonResponse(['checkout_url' => $payments->start($found)]);
    }
}
