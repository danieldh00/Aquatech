<?php

namespace App\Domains\Orderpick\Http;

use App\Domains\Orderpick\Picking;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/orderpick/orders/{order}/pick: ships the picked pieces as one shipment. What is less stays on backorder;
 * the last shipment marks the order shipped. The answer has the shipment, not the order (no prices, no address).
 */
final class PickOrderController
{
    public function __invoke(PickOrderRequest $request, string $order, Picking $picking): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return new JsonResponse($picking->pick($order, $request->picked(), $request->shipmentCount(), $actor, $request->reasons(), $request->clientId(), $request->trackingCode(), $request->boolean('take_over')), 201);
    }
}
