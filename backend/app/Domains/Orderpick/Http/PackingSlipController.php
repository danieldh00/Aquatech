<?php

namespace App\Domains\Orderpick\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Orderpick\CustomerPackingSlips;
use App\Domains\Orderpick\OrderSource;
use App\Domains\Orderpick\PackingSlip;
use App\Domains\Orderpick\ShipmentRefused;
use App\Domains\Orderpick\Shipments;
use App\Domains\Settings\DocumentFrames;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /api/orderpick/orders/{order}/shipments/{shipment}/packing-slip.pdf: the packing slip of one shipment, with the
 * pieces of that shipment and what was shipped before it. A dropshipping order gets the customer's own packing slip
 * instead (ADR 0093), for every shipment.
 */
final class PackingSlipController
{
    public function __invoke(Request $request, string $order, string $shipment, OrderSource $orders, DocumentFrames $frames, AuditLog $audit, CustomerPackingSlips $customerSlips): Response
    {
        $found = $orders->find($order) ?? throw new ShipmentRefused(404, 'not_found');
        $shipments = Shipments::ofOrder($found->id);
        $before = [];
        $current = null;
        foreach ($shipments as $entry) {
            if ($entry['id'] === strtolower($shipment)) {
                $current = $entry;
                break;
            }
            foreach (is_array($entry['lines']) ? $entry['lines'] : [] as $line) {
                if (is_array($line) && is_string($line['line_id'] ?? null) && is_int($line['qty'] ?? null)) {
                    $before[$line['line_id']] = ($before[$line['line_id']] ?? 0) + $line['qty'];
                }
            }
        }
        if ($current === null) {
            throw new ShipmentRefused(404, 'shipment_not_found');
        }
        $number = is_int($current['number']) ? $current['number'] : 1;
        $title = ($number > 1 ? 'Vervolglevering ' : 'Pakbon ').$found->number;
        $customerSlip = $customerSlips->forParcel($found->id);
        $pdf = $customerSlip ?? PackingSlip::make($frames->make($title), $found, $current, $before);
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('orderpick.packing_slip', $actor->id, ['order' => $found->number, 'shipment' => $number, ...($customerSlip !== null ? ['customer_slip' => true] : [])]);

        return PdfResponse::make($pdf, $title.($number > 1 ? '-'.$number : '').'.pdf');
    }
}
