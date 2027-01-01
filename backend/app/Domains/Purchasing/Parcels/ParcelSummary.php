<?php

namespace App\Domains\Purchasing\Parcels;

use Illuminate\Support\Collection;

/**
 * The parcels of one purchase order in one line for staff (Melding: TAK-0659): the parcel that is furthest behind, and the day
 * the last one arrives.
 */
final class ParcelSummary
{
    /** From what needs attention to what is done; '' is a parcel without news. */
    private const array ORDER = [Parcel::PROBLEM, Parcel::AT_PICKUP_POINT, '', Parcel::NOT_SENT, Parcel::ANNOUNCED, Parcel::UNDERWAY, Parcel::OUT_FOR_DELIVERY, Parcel::DELIVERED];

    /**
     * @param  Collection<int, Parcel>  $parcels
     * @return array{parcels: int, status: string, expected_on: string|null}|null
     */
    public static function of(Collection $parcels): ?array
    {
        if ($parcels->isEmpty()) {
            return null;
        }
        $last = null;
        $known = true;
        foreach ($parcels as $parcel) {
            if ($parcel->arrived()) {
                continue;
            }
            $day = $parcel->manual_expected_on ?? ($parcel->problem() ? null : $parcel->expected_on);
            $known = $known && $day !== null;
            $last = $day !== null && ($last === null || $day->greaterThan($last)) ? $day : $last;
        }
        $places = $parcels->map(static fn (Parcel $parcel): int => (int) array_search($parcel->manual_status ?? $parcel->status, self::ORDER, true));

        return ['parcels' => $parcels->count(), 'status' => self::ORDER[(int) $places->min()], 'expected_on' => $known ? $last?->toDateString() : null];
    }
}
