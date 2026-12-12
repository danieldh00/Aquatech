<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrders;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Creates a purchase order in concept.
 */
final class StoreOrderController
{
    public function __invoke(OrderRequest $request, PurchaseOrders $orders, OrderData $data, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $order = $orders->create($request->order(), $actor->id);
        $audit->record('purchasing.order_created', $actor->id, ['order' => $order->number]);

        return new JsonResponse($data->detail($order), 201);
    }
}
