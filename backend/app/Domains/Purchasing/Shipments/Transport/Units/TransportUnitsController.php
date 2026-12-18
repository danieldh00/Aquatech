<?php

namespace App\Domains\Purchasing\Shipments\Transport\Units;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Shipment units of a transport order (Melding: TAK-0035): read, save, propose from the lines behind it and work out
 * the smallest stacking when colli are taped together. Every answer about an order carries the warnings against the
 * limits of its service.
 */
final class TransportUnitsController
{
    public function __construct(private readonly CarrierLimits $limits) {}

    public function show(TransportOrder $transportOrder): JsonResponse
    {
        return new JsonResponse($this->data($transportOrder));
    }

    public function update(TransportUnitsRequest $request, TransportOrder $transportOrder, AuditLog $audit): JsonResponse
    {
        if (in_array($transportOrder->status, [TransportOrder::CANCELLED, TransportOrder::QUOTE_NOT_CHOSEN], true)) {
            throw ValidationException::withMessages(['units' => 'Een geannuleerde transportopdracht of niet gekozen prijsaanvraag kan niet meer worden gewijzigd.']);
        }
        $units = $request->units();
        $transportOrder->forceFill(['units' => $units])->save();
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('purchasing.transport_units_updated', $actor->id, ['number' => $transportOrder->number, 'units' => count($units)]);

        return new JsonResponse($this->data($transportOrder));
    }

    public function suggest(TransportOrder $transportOrder, UnitProposal $proposal): JsonResponse
    {
        $result = $proposal->for($transportOrder);

        return new JsonResponse([...$result, 'warnings' => ShipmentUnits::check($result['units'], $this->limits->for($transportOrder))]);
    }

    public function stack(StackingRequest $request): JsonResponse
    {
        return new JsonResponse(['options' => ShipmentUnits::stackings($request->pieces())]);
    }

    /**
     * @return array{transport_order_id: string, units: list<array<string, mixed>>, limits: array<string, int|null>, warnings: list<array{index: int, message: string, split_into: int|null}>}
     */
    private function data(TransportOrder $order): array
    {
        $units = ShipmentUnits::clean($order->units ?? []);
        $limits = $this->limits->for($order);

        return ['transport_order_id' => $order->id, 'units' => $units, 'limits' => $limits, 'warnings' => ShipmentUnits::check($units, $limits)];
    }
}
