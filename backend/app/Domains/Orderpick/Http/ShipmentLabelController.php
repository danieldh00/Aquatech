<?php

namespace App\Domains\Orderpick\Http;

use App\Domains\Orderpick\OrderSource;
use App\Domains\Orderpick\ShipmentRefused;
use App\Domains\Orderpick\ShippingLabels;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * POST /api/orderpick/orders/{order}/shipments/{shipment}/label: the DPD label of a shipment. Made at DPD the first
 * time (a paid parcel), afterwards the stored label is printed again.
 */
final class ShipmentLabelController
{
    public function __invoke(Request $request, string $order, string $shipment, OrderSource $orders, ShippingLabels $labels): Response
    {
        $found = $orders->find($order) ?? throw new ShipmentRefused(404, 'not_found');
        /** @var User $actor */
        $actor = $request->user();
        $label = $labels->label($found, strtolower($shipment), $actor, $request->boolean('confirm_pending'));

        return PdfResponse::make($label['pdf'], $label['file_name']);
    }
}
