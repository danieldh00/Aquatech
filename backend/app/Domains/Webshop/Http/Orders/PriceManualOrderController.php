<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\ManualOrders;
use Illuminate\Http\JsonResponse;

/**
 * The lines of a sales order entered by hand with the price of the customer, the free stock per line and the totals
 * (TAK-0040). Saves nothing.
 */
final class PriceManualOrderController
{
    public function __invoke(PriceManualOrderRequest $request, ManualOrders $orders): JsonResponse
    {
        return new JsonResponse($orders->price($request->entry()));
    }
}
