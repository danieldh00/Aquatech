<?php

namespace App\Domains\Purchasing\Shipments;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PUT /api/purchasing/shipments/{shipment}/legs: replaces the legs of a shipment (Melding: TAK-0088), each with its own
 * ports, vessel and dates. The answer is the whole shipment.
 */
final class ShipmentLegController
{
    public function __invoke(Request $request, Shipment $shipment, ShipmentData $data): JsonResponse
    {
        $input = $request->validate([
            'legs' => ['present', 'array', 'max:6'],
            'legs.*.load_port' => ['nullable', 'string', 'max:80'],
            'legs.*.discharge_port' => ['nullable', 'string', 'max:80'],
            'legs.*.vessel' => ['nullable', 'string', 'max:80'],
            'legs.*.vessel_imo' => ['nullable', 'string', 'max:10'],
            'legs.*.departure_on' => ['nullable', 'date_format:Y-m-d'],
            'legs.*.arrival_on' => ['nullable', 'date_format:Y-m-d'],
        ]);
        DB::transaction(function () use ($shipment, $input): void {
            // Two saves at the same moment would otherwise both delete first and then both insert their legs.
            Shipment::query()->whereKey($shipment->id)->lockForUpdate()->first();
            ShipmentLeg::query()->where('shipment_id', $shipment->id)->delete();
            $position = 0;
            foreach ($input['legs'] as $leg) {
                ShipmentLeg::query()->create([
                    'shipment_id' => $shipment->id,
                    'position' => ++$position,
                    'load_port' => trim((string) ($leg['load_port'] ?? '')),
                    'discharge_port' => trim((string) ($leg['discharge_port'] ?? '')),
                    'vessel' => trim((string) ($leg['vessel'] ?? '')),
                    'vessel_imo' => trim((string) ($leg['vessel_imo'] ?? '')),
                    'departure_on' => $leg['departure_on'] ?? null,
                    'arrival_on' => $leg['arrival_on'] ?? null,
                ]);
            }
        });

        return new JsonResponse($data->detail($shipment));
    }
}
