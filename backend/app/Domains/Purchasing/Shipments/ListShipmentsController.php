<?php

namespace App\Domains\Purchasing\Shipments;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/purchasing/shipments[?status=]: all shipments, soonest expected arrival first.
 */
final class ListShipmentsController
{
    public function __invoke(Request $request, ShipmentData $data, ShipmentSchedule $schedule): JsonResponse
    {
        $request->validate(['status' => ['sometimes', 'in:'.implode(',', Shipment::STATUSES).',open']]);
        $query = Shipment::query();
        $status = $request->query('status');
        if ($status === 'open') {
            $query->whereIn('status', Shipment::OPEN_STATUSES);
        } elseif (is_string($status)) {
            $query->where('status', $status);
        }
        $shipments = $query->orderByDesc('created_at')->limit(500)->get()->all();
        $arrival = [];
        foreach ($shipments as $shipment) {
            $arrival[$shipment->id] = $schedule->dates($shipment)['arrival_on'];
        }
        // Soonest arrival first; shipments without a known arrival last.
        usort($shipments, static fn (Shipment $left, Shipment $right): int => [$arrival[$left->id] === null, $arrival[$left->id]] <=> [$arrival[$right->id] === null, $arrival[$right->id]]);
        $rows = array_map(fn (Shipment $shipment): array => $data->summary($shipment), $shipments);

        return new JsonResponse(['shipments' => $rows]);
    }
}
