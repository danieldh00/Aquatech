<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrders;
use App\Domains\Purchasing\ReceiptTurns;
use App\Domains\Stock\Freight\FreightInvoices;
use App\Models\User;
use App\Support\Http\Idempotency;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Creates a purchase order and receives all of it at once (goods that are already here), all or nothing. Freight on
 * the slip (ADR 0120) is spread over the received articles by their freight rules (source `handmatig`); a freight
 * invoice replaces it later. With an `Idempotency-Key` a repeated request (a retry after a lost answer) returns the
 * first receipt and books nothing (Melding: TAK-0380).
 */
final class StoreReceivedOrderController
{
    public function __construct(private readonly ReceiptTurns $turns) {}

    public function __invoke(OrderRequest $request, PurchaseOrders $orders, FreightInvoices $freightInvoices, OrderData $data, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $input = $request->order();
        $freight = $request->freight();

        return Idempotency::once($request, 'purchasing.orders.store-received', $actor->id, hash('sha256', (string) json_encode([$input, $freight])), fn (): JsonResponse => $this->book($input, $freight, $actor, $orders, $freightInvoices, $data, $audit));
    }

    /**
     * @param  array{supplier_id: string, expected_on: string|null, notes: string, supplier_reference: string, lines: list<array{article_id: string, quantity: string, unit_cost_cents: int|null, supplier_sku: string, pack_name: string, pack_qty: int|null}>}  $input
     * @param  array{cents: int, note: string}  $freight
     */
    private function book(array $input, array $freight, User $actor, PurchaseOrders $orders, FreightInvoices $freightInvoices, OrderData $data, AuditLog $audit): JsonResponse
    {
        $order = DB::transaction(function () use ($input, $orders, $freightInvoices, $freight, $actor): PurchaseOrder {
            $order = $orders->createReceived($input, $actor->id);
            if ($freight['cents'] > 0) {
                $freightInvoices->applyManual($freightInvoices->layerIdsForSource('inkoop:'.$order->number), $freight['cents']);
                $order->forceFill(['freight_cents' => $freight['cents'], 'freight_note' => $freight['note']])->save();
            }

            return $order;
        });
        $audit->record('purchasing.order_received', $actor->id, ['order' => $order->number, 'direct' => true, 'freight_cents' => $freight['cents']]);

        return new JsonResponse([...$data->detail($order), 'ready_orders' => $this->turns->after($order)], 201);
    }
}
