<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrders;
use App\Domains\Purchasing\ReceiptTurns;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Books a receipt on an ordered order, all or nothing.
 */
final class ReceiveOrderController
{
    public function __invoke(ReceiveRequest $request, PurchaseOrder $order, PurchaseOrders $orders, OrderData $data, ReceiptTurns $turns, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $order = $orders->receive($order, $request->entries(), $request->boolean('allow_over'), $actor->id);
        $audit->record('purchasing.order_received', $actor->id, ['order' => $order->number, 'lines' => count($request->entries())]);

        return new JsonResponse([...$data->detail($order), 'ready_orders' => $turns->after($order, $request->entries())]);
    }
}
