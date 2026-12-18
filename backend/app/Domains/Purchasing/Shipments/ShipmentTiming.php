<?php

namespace App\Domains\Purchasing\Shipments;

use Carbon\CarbonImmutable;

/**
 * Compares what was planned with what happened (Melding: TAK-0088): the deviation of a shipment and of its orders, and
 * the average transit time and deviation over earlier shipments on the same route. Reading only.
 */
final class ShipmentTiming
{
    /** From this many days early or late a deviation is flagged. */
    public const int FLAG_DAYS = 3;

    /** Earlier shipments on a route that count towards its average. */
    private const int ROUTE_SAMPLE = 50;

    /**
     * Days the real arrival lies after the planned one (negative = early); null while the shipment has not arrived or
     * there is no plan to compare with. See `plannedArrival`.
     */
    public function deviationDays(Shipment $shipment): ?int
    {
        if ($shipment->arrival_on === null) {
            return null;
        }
        $planned = $this->plannedArrival($shipment);

        return $planned === null ? null : $this->days($planned, CarbonImmutable::instance($shipment->arrival_on));
    }

    /**
     * Days an order came in after the date its supplier promised, from the real arrival of the shipment.
     */
    public function orderDeviationDays(Shipment $shipment, ?\DateTimeInterface $expectedOn): ?int
    {
        if ($shipment->arrival_on === null || $expectedOn === null) {
            return null;
        }

        return $this->days(CarbonImmutable::instance($expectedOn), CarbonImmutable::instance($shipment->arrival_on));
    }

    /** True when the deviation is large enough to flag. */
    public function flagged(?int $deviation): bool
    {
        return $deviation !== null && abs($deviation) >= self::FLAG_DAYS;
    }

    /**
     * Average over earlier arrived shipments with the same load and discharge port.
     *
     * @return array{count: int, average_transit_days: int|null, average_deviation_days: float|null}|null
     */
    public function routeAverage(Shipment $shipment): ?array
    {
        if ($shipment->load_port === '' || $shipment->discharge_port === '') {
            return null;
        }
        $rows = Shipment::query()
            ->where('id', '!=', $shipment->id)
            ->whereIn('status', [Shipment::ARRIVED, Shipment::RECEIVED])
            ->whereRaw('lower(load_port) = ?', [mb_strtolower($shipment->load_port)])
            ->whereRaw('lower(discharge_port) = ?', [mb_strtolower($shipment->discharge_port)])
            ->whereNotNull('arrival_on')->whereNotNull('departure_on')
            ->orderByDesc('arrival_on')->limit(self::ROUTE_SAMPLE)->get();
        if ($rows->isEmpty()) {
            return null;
        }
        $transit = [];
        $deviations = [];
        foreach ($rows as $row) {
            if ($row->departure_on === null || $row->arrival_on === null) {
                continue;
            }
            $transit[] = $this->days(CarbonImmutable::instance($row->departure_on), CarbonImmutable::instance($row->arrival_on));
            $deviation = $this->deviationDays($row);
            if ($deviation !== null) {
                $deviations[] = $deviation;
            }
        }
        if ($transit === []) {
            return null;
        }

        return [
            'count' => count($transit),
            'average_transit_days' => (int) round(array_sum($transit) / count($transit)),
            'average_deviation_days' => $deviations === [] ? null : round(array_sum($deviations) / count($deviations), 1),
        ];
    }

    /** The plan: departure plus transit days; without those the ETA that was entered (which may have been corrected since). */
    private function plannedArrival(Shipment $shipment): ?CarbonImmutable
    {
        if ($shipment->departure_on !== null && $shipment->transit_days !== null) {
            return CarbonImmutable::instance($shipment->departure_on)->addDays($shipment->transit_days);
        }

        return $shipment->eta_on !== null ? CarbonImmutable::instance($shipment->eta_on) : null;
    }

    /** Whole calendar days from one date to another, whatever the time zones. */
    private function days(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) CarbonImmutable::parse($from->toDateString(), 'UTC')->diffInDays(CarbonImmutable::parse($to->toDateString(), 'UTC'), false);
    }
}
