<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrders;
use App\Models\User;
use App\Support\Http\Idempotency;
use Illuminate\Http\JsonResponse;

/**
 * Creates a purchase order in concept. With an `Idempotency-Key` a repeated request (a retry after a lost answer)
 * returns the first order instead of making a second one (Melding: TAK-0380).
 */
final class StoreOrderController
{
    public function __invoke(OrderRequest $request, PurchaseOrders $orders, OrderData $data, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $input = $request->order();

        return Idempotency::once($request, 'purchasing.orders.store', $actor->id, hash('sha256', (string) json_encode($input)), function () use ($input, $orders, $actor, $audit, $data): JsonResponse {
            $order = $orders->create($input, $actor->id);
            $audit->record('purchasing.order_created', $actor->id, ['order' => $order->number]);

            return new JsonResponse($data->detail($order), 201);
        });
    }
}
