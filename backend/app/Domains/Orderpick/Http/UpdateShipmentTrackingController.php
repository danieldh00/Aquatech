<?php

namespace App\Domains\Orderpick\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Orderpick\Shipment;
use App\Domains\Orderpick\Shipments;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/orderpick/orders/{order}/shipments/{shipment}/tracking: sets or clears the tracking code of a shipment, for a
 * shipment without a DPD label (own transport, pallet). The code goes into the shipment mail that is still to be sent.
 */
final class UpdateShipmentTrackingController
{
    public function __invoke(UpdateShipmentTrackingRequest $request, string $order, string $shipment, AuditLog $audit): JsonResponse
    {
        $found = Shipment::query()->select(Shipment::COLUMNS)->where('web_order_id', $order)->whereKey($shipment)->first();
        if ($found === null) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'not_found'], 404);
        }
        // One conditional update: the code of a made DPD label is the label's, also when the label is made at this very moment.
        $changed = Shipment::query()->whereKey($found->id)->whereNull('label_at')->update(['tracking_code' => $request->code()]);
        if ($changed === 0) {
            return new JsonResponse(['message' => __('webshop.tracking_has_label'), 'code' => 'has_label'], 409);
        }
        $found->tracking_code = $request->code();
        $audit->record('orderpick.tracking_set', $request->user()?->id, ['order' => $order, 'shipment' => $found->number]);

        return new JsonResponse(['shipment' => Shipments::data($found->load(['lines' => fn ($query) => $query->select(['id', 'shipment_id', 'web_order_line_id', 'qty'])]))]);
    }
}
