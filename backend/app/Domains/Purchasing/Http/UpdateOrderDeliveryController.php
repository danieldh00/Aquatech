<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\CustomerOrders\CustomerOrderSupply;
use App\Domains\Purchasing\PurchaseOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/purchasing/orders/{order}/delivery {kind, location_id, address}: where the supplier delivers (Melding: TAK-0022,
 * TAK-0651): one of our own locations, another address or, for a customer order, the customer.
 */
final class UpdateOrderDeliveryController
{
    public function __invoke(UpdateOrderDeliveryRequest $request, PurchaseOrder $order, CustomerOrderSupply $supply, OrderData $data, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array<string, mixed> $address */
        $address = $request->array('address');
        $order = $supply->setDelivery($order, $request->string('kind')->toString(), $address, $request->filled('location_id') ? $request->string('location_id')->toString() : null);
        $audit->record('purchasing.order_delivery', $actor->id, ['order' => $order->number, 'kind' => $order->delivery_kind]);

        return new JsonResponse($data->detail($order));
    }
}
