<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderPlacer;
use Illuminate\Http\JsonResponse;

/**
 * Places an order for the shop (ADR 0046). A guest order answers with its access token once; the shop keeps it in a
 * cookie and in the link of the order mail. Only its hash is stored.
 */
final class PlaceOrderController
{
    public function __invoke(PlaceOrderRequest $request, OrderPlacer $placer): JsonResponse
    {
        $placed = $placer->place($request->order());
        $order = OrderData::find($placed['order']->id);
        abort_if($order === null, 500);

        return new JsonResponse(['order' => OrderData::full($order, $order->lines), 'guest_token' => $placed['guest_token']], 201);
    }
}
