<?php

namespace App\Domains\Purchasing\Shipments;

use Carbon\CarbonImmutable;

/**
 * Calculates the dates of a shipment from its lead-time planning (Melding: TAK-0033). A date that was entered by hand
 * always wins over the calculated one, so the planner can correct a delay at any moment.
 *
 *   ready      = ready_on, otherwise production_start_on + production_days
 *   departure  = departure_on, otherwise ready
 *   arrival    = arrival_on (actual), otherwise eta_on (entered), otherwise ais_eta_on (from the ship's AIS signal,
 *                TAK-0088), otherwise departure + transit_days
 *   delivery   = arrival + handling_days (expected at our warehouse)
 *   pickup     = arrival + free_time_days (last day the container may be collected without costs)
 */
final class ShipmentSchedule
{
    /**
     * @return array{ready_on: string|null, departure_on: string|null, arrival_on: string|null, arrival_actual: bool, delivery_on: string|null, pickup_deadline_on: string|null, days_until_pickup_deadline: int|null}
     */
    public function dates(Shipment $shipment, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::now('Europe/Amsterdam')->startOfDay();
        $ready = $shipment->ready_on !== null
            ? CarbonImmutable::instance($shipment->ready_on)
            : $this->plus($shipment->production_start_on, $shipment->production_days);
        $departure = $shipment->departure_on !== null ? CarbonImmutable::instance($shipment->departure_on) : $ready;
        $arrival = match (true) {
            $shipment->arrival_on !== null => CarbonImmutable::instance($shipment->arrival_on),
            $shipment->eta_on !== null => CarbonImmutable::instance($shipment->eta_on),
            // An ETA before the departure is the ship's call at the loading port (Melding: TAK-0532).
            $shipment->ais_eta_on !== null && ($departure === null || $shipment->ais_eta_on->toDateString() >= $departure->toDateString()) => CarbonImmutable::instance($shipment->ais_eta_on),
            default => $this->plus($departure, $shipment->transit_days),
        };
        $delivery = $this->plus($arrival, $shipment->handling_days);
        $pickup = $this->plus($arrival, $shipment->free_time_days);

        return [
            'ready_on' => $ready?->toDateString(),
            'departure_on' => $departure?->toDateString(),
            'arrival_on' => $arrival?->toDateString(),
            'arrival_actual' => $shipment->arrival_on !== null,
            'delivery_on' => $delivery?->toDateString(),
            'pickup_deadline_on' => $pickup?->toDateString(),
            'days_until_pickup_deadline' => $pickup === null ? null : $this->calendarDays($today, $pickup),
        ];
    }

    /** Whole calendar days from one date to another (negative when the second lies before the first), whatever the time zones. */
    private function calendarDays(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) CarbonImmutable::parse($from->toDateString(), 'UTC')->diffInDays(CarbonImmutable::parse($to->toDateString(), 'UTC'), false);
    }

    /** Adds whole days to a date; empty when the date or the number of days is unknown. */
    private function plus(?\DateTimeInterface $date, ?int $days): ?CarbonImmutable
    {
        if ($date === null || $days === null) {
            return null;
        }

        return CarbonImmutable::instance($date)->addDays($days);
    }
}
