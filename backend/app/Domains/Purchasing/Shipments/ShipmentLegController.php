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
        /** @var list<array<string, string|null>> $legs */
        $legs = $input['legs'];
        DB::transaction(function () use ($shipment, $legs): void {
            // Two saves at the same moment would otherwise both delete first and then both insert their legs.
            Shipment::query()->whereKey($shipment->id)->lockForUpdate()->first();
            // What the AIS feed reported stays with a vessel that is still on the shipment.
            $known = ShipmentLeg::query()->where('shipment_id', $shipment->id)->where('vessel_imo', '!=', '')->get()->keyBy('vessel_imo');
            ShipmentLeg::query()->where('shipment_id', $shipment->id)->delete();
            $position = 0;
            foreach ($legs as $leg) {
                $before = $known->get(trim($leg['vessel_imo'] ?? ''));
                ShipmentLeg::query()->create([
                    'mmsi' => $before?->mmsi,
                    'ais_eta_at' => $before?->ais_eta_at,
                    'ais_destination' => $before->ais_destination ?? '',
                    'ais_seen_at' => $before?->ais_seen_at,
                    'shipment_id' => $shipment->id,
                    'position' => ++$position,
                    'load_port' => trim($leg['load_port'] ?? ''),
                    'discharge_port' => trim($leg['discharge_port'] ?? ''),
                    'vessel' => trim($leg['vessel'] ?? ''),
                    'vessel_imo' => trim($leg['vessel_imo'] ?? ''),
                    'departure_on' => $leg['departure_on'] ?? null,
                    'arrival_on' => $leg['arrival_on'] ?? null,
                ]);
            }
            // The AIS ETA of the shipment follows the last vessel: a vessel that was swapped out takes its ETA with it.
            $last = ShipmentLeg::query()->where('shipment_id', $shipment->id)->where('vessel_imo', '!=', '')->orderByDesc('position')->first();
            Shipment::query()->whereKey($shipment->id)->update([
                'ais_eta_on' => $last?->ais_eta_at?->setTimezone('Europe/Amsterdam')->toDateString(),
                'ais_seen_at' => $last?->ais_seen_at,
            ]);
        });

        return new JsonResponse($data->detail($shipment));
    }
}
