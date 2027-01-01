<?php

namespace App\Domains\Purchasing\Parcels;

/**
 * Asks one carrier about one parcel (Melding: TAK-0649), with the API that carrier offers for it. Only the number is sent:
 * never a postcode, a name or anything of the order.
 */
interface CarrierClient
{
    /** At most this many parcels per round. */
    public function perRound(): int;

    /** Seconds between two questions. */
    public function pause(): int;

    /** Minutes before the same parcel is asked again. */
    public function interval(): int;

    /**
     * @return CarrierNews|null null when the carrier does not know the number (yet)
     *
     * @throws CarrierError
     */
    public function news(string $number): ?CarrierNews;
}
