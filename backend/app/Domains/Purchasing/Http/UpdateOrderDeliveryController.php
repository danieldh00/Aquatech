<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\CustomerOrders\CustomerOrderSupply;
use App\Domains\Purchasing\PurchaseOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PUT /api/purchasing/orders/{order}/delivery {kind, address}: where the supplier delivers a concept for a customer
 * order (Melding: TAK-0022): the customer, our warehouse or another address.
 */
final class UpdateOrderDeliveryController
{
    public function __invoke(Request $request, PurchaseOrder $order, CustomerOrderSupply $supply, OrderData $data, AuditLog $audit): JsonResponse
    {
        $request->validate([
            'kind' => ['required', 'string', 'max:10'],
            'address' => ['nullable', 'array:name,street,postcode,city,country'],
            'address.*' => ['nullable', 'string', 'max:120'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        /** @var array<string, mixed> $address */
        $address = $request->array('address');
        $order = $supply->setDelivery($order, $request->string('kind')->toString(), $address);
        $audit->record('purchasing.order_delivery', $actor->id, ['order' => $order->number, 'kind' => $order->delivery_kind]);

        return new JsonResponse($data->detail($order));
    }
}
