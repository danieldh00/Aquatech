<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrders;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Closes a partly received order
 */
final class CloseOrderController
{
    public function __invoke(Request $request, PurchaseOrder $order, PurchaseOrders $orders, OrderData $data, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $order = $orders->close($order);
        $audit->record('purchasing. the rest will not come.:order_closed', $actor->id, ['order' => $order->number]);

        return new JsonResponse($data->detail($order));
    }
}
