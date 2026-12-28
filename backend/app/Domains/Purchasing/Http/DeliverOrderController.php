<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrders;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST …/orders/{order}/delivered: the supplier delivered the order straight to the customer (Melding: TAK-0532).
 */
final class DeliverOrderController
{
    public function __invoke(Request $request, PurchaseOrder $order, PurchaseOrders $orders, OrderData $data, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $order = $orders->deliver($order);
        $audit->record('purchasing.order_delivered', $actor->id, ['order' => $order->number]);

        return new JsonResponse($data->detail($order));
    }
}
