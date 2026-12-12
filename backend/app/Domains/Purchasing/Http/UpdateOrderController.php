<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrders;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Changes a purchase order in concept; an automatic proposal becomes manual.
 */
final class UpdateOrderController
{
    public function __invoke(OrderRequest $request, PurchaseOrder $order, PurchaseOrders $orders, OrderData $data, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $order = $orders->update($order, $request->order());
        $audit->record('purchasing.order_updated', $actor->id, ['order' => $order->number]);

        return new JsonResponse($data->detail($order));
    }
}
