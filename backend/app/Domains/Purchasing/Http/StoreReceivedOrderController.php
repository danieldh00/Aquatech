<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrders;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Creates a purchase order and receives all of it at once (goods that are already here), all or nothing.
 */
final class StoreReceivedOrderController
{
    public function __invoke(OrderRequest $request, PurchaseOrders $orders, OrderData $data, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $order = $orders->createReceived($request->order(), $actor->id);
        $audit->record('purchasing.order_received', $actor->id, ['order' => $order->number, 'direct' => true]);

        return new JsonResponse($data->detail($order), 201);
    }
}
