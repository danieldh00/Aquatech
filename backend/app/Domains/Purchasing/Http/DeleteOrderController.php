<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrders;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Throws a concept away.
 */
final class DeleteOrderController
{
    public function __invoke(Request $request, PurchaseOrder $order, PurchaseOrders $orders, AuditLog $audit): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $orders->delete($order);
        $audit->record('purchasing.order_deleted', $actor->id, ['order' => $order->number]);

        return new Response(status: 204);
    }
}
