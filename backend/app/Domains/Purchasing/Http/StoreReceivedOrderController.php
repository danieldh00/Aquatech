<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrders;
use App\Domains\Stock\Freight\FreightInvoices;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Creates a purchase order and receives all of it at once (goods that are already here), all or nothing. Freight on
 * the slip (ADR 0120) is spread over the received articles by their freight rules (source `handmatig`); a freight
 * invoice replaces it later.
 */
final class StoreReceivedOrderController
{
    public function __invoke(OrderRequest $request, PurchaseOrders $orders, FreightInvoices $freightInvoices, OrderData $data, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $freight = $request->freight();
        $order = DB::transaction(function () use ($request, $orders, $freightInvoices, $freight, $actor): PurchaseOrder {
            $order = $orders->createReceived($request->order(), $actor->id);
            if ($freight['cents'] > 0) {
                $freightInvoices->applyManual($freightInvoices->layerIdsForSource('inkoop:'.$order->number), $freight['cents']);
                $order->forceFill(['freight_cents' => $freight['cents'], 'freight_note' => $freight['note']])->save();
            }

            return $order;
        });
        $audit->record('purchasing.order_received', $actor->id, ['order' => $order->number, 'direct' => true, 'freight_cents' => $freight['cents']]);

        return new JsonResponse($data->detail($order), 201);
    }
}
