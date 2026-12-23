<?php

namespace App\Domains\Webshop\SalesShipments;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\Quote;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Shipments of sales orders (Melding: TAK-0034): list per order or quote, make, show, change and delete. Every answer
 * is the whole shipment, so the screen redraws from one response. Right `voorraad`, checked by the routes.
 */
final class SalesShipmentController
{
    public function index(ListSalesShipmentsRequest $request, SalesShipmentData $data): JsonResponse
    {
        $query = SalesShipment::query()->orderBy('number');
        if ($request->filled('web_order_id')) {
            $query->where('web_order_id', $request->string('web_order_id')->toString());
        }
        if ($request->filled('quote_id')) {
            $query->where('quote_id', $request->string('quote_id')->toString());
        }

        return new JsonResponse(['shipments' => $data->summaries($query->limit(200)->get())]);
    }

    /** What a new shipment of this order starts with, so the form shows it before saving (Melding: TAK-0395). */
    public function defaults(ShipmentDefaultsRequest $request, SalesShipments $shipments): JsonResponse
    {
        $order = WebOrder::query()->findOrFail($request->string('web_order_id')->toString());

        return new JsonResponse($shipments->orderDefaults($order));
    }

    public function store(SalesShipmentRequest $request, SalesShipments $shipments, SalesShipmentData $data, AuditLog $audit): JsonResponse
    {
        $order = $request->filled('web_order_id') ? WebOrder::query()->find($request->string('web_order_id')->toString()) : null;
        $quoteId = $request->filled('quote_id') ? Quote::query()->whereKey($request->string('quote_id')->toString())->value('id') : null;
        if ($order === null && ! is_string($quoteId)) {
            return new JsonResponse(['message' => 'De bestelling of offerte bestaat niet.', 'code' => 'not_found'], 404);
        }
        $shipment = $shipments->create($order, is_string($quoteId) ? $quoteId : null, $request->fields(), $this->actor($request)->id);
        $audit->record('sales.shipment_created', $this->actor($request)->id, ['number' => $shipment->number]);

        return new JsonResponse($data->detail($shipment), 201);
    }

    public function show(SalesShipment $shipment, SalesShipmentData $data): JsonResponse
    {
        return new JsonResponse($data->detail($shipment));
    }

    public function update(SalesShipmentRequest $request, SalesShipment $shipment, SalesShipments $shipments, SalesShipmentData $data, AuditLog $audit): JsonResponse
    {
        $shipments->update($shipment, $request->fields());
        $audit->record('sales.shipment_updated', $this->actor($request)->id, ['number' => $shipment->number, 'status' => $shipment->status]);

        return new JsonResponse($data->detail($shipment));
    }

    public function destroy(SalesShipment $shipment, SalesShipments $shipments, Request $request, AuditLog $audit): JsonResponse
    {
        $shipments->delete($shipment);
        $audit->record('sales.shipment_deleted', $this->actor($request)->id, ['number' => $shipment->number]);

        return new JsonResponse(['deleted' => true]);
    }

    private function actor(Request $request): User
    {
        /** @var User $actor */
        $actor = $request->user();

        return $actor;
    }
}
