<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\GoodsReceipts;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrders;
use App\Domains\Purchasing\Quantity;
use App\Domains\Purchasing\ReceiptTurns;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/orderpick/receipts/{order}/receive: books what the warehouse counted, all or nothing (409 `changed` when the
 * order was received meanwhile, 409 `over_received` without `allow_over`). The answer has no prices.
 */
final class ReceiveReceiptController
{
    public function __invoke(ReceiveRequest $request, PurchaseOrder $order, PurchaseOrders $orders, GoodsReceipts $receipts, ReceiptTurns $turns, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $receipts->assertReceivable($order);
        $entries = $request->entries();
        $order = $orders->receive($order, $entries, $request->boolean('allow_over'), $actor->id);
        $pieces = 0;
        foreach ($entries as $entry) {
            $pieces += Quantity::toUnits($entry['quantity']);
        }
        $audit->record('orderpick.goods_received', $actor->id, ['order' => $order->number, 'status' => $order->status, 'lines' => count($entries), 'pieces' => Quantity::format($pieces)]);

        return new JsonResponse([
            'number' => $order->number,
            'status' => $order->status,
            'complete' => $order->status === PurchaseOrder::RECEIVED,
            'pieces' => Quantity::format($pieces),
            'ready_orders' => $turns->after($order, $entries),
            'lines' => array_map(static fn (array $entry): array => ['line_id' => $entry['line_id'], 'quantity' => $entry['quantity']], $entries),
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
