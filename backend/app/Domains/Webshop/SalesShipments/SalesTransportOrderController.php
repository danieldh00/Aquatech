<?php

namespace App\Domains\Webshop\SalesShipments;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\Shipments\ShipmentData;
use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use App\Domains\Purchasing\Shipments\Transport\TransportOrderController;
use App\Domains\Purchasing\Shipments\Transport\TransportOrderMailer;
use App\Domains\Purchasing\Shipments\Transport\TransportOrderRequest;
use App\Domains\Purchasing\Shipments\Transport\TransportOrders;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Transport orders and price requests of a sales shipment (Melding: TAK-0034). Changing, mailing, the PDF and deleting use
 * the routes of the purchase transport orders; this controller makes one and converts a price request into an order.
 */
final class SalesTransportOrderController
{
    public function store(TransportOrderRequest $request, SalesShipment $shipment, TransportOrders $orders, SalesShipmentData $data, AuditLog $audit): JsonResponse
    {
        $order = $orders->createForSales($shipment, $request->fields(), $this->actor($request)->id);
        $audit->record('sales.transport_order_created', $this->actor($request)->id, ['number' => $order->number, 'kind' => $order->kind, 'shipment' => $shipment->number]);

        return new JsonResponse($data->detail($shipment), 201);
    }

    /** One button: the answered price request becomes the order at the agreed price; with `send` it is mailed as an order at once. */
    public function convert(Request $request, TransportOrder $transportOrder, TransportOrders $orders, TransportOrderMailer $mailer, ShipmentData $shipmentData, TransportOrderController $parent, AuditLog $audit): JsonResponse
    {
        $request->validate(['send' => ['sometimes', 'boolean']]);
        $order = $orders->convert($transportOrder);
        $audit->record('sales.transport_order_converted', $this->actor($request)->id, ['number' => $order->number]);
        if ($request->boolean('send')) {
            $mailer->send($order, null, null, null, false, $this->actor($request)->id);
        }

        return new JsonResponse($parent->detailOf($order, $shipmentData));
    }

    private function actor(Request $request): User
    {
        /** @var User $actor */
        $actor = $request->user();

        return $actor;
    }
}
