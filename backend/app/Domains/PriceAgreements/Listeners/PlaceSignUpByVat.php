<?php

namespace App\Domains\PriceAgreements\Listeners;

use App\Domains\Klanten\BusinessRequested;
use App\Domains\PriceAgreements\SignUps;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * A new business sign-up with a VAT number that VIES calls valid becomes a business customer in group Basis by
 * itself (ADR 0150, Melding: TAK-0043). It stays in Klanten > Nieuwe aanmeldingen until staff confirms the group.
 * Invalid or VIES unreachable: the customer keeps the normal (private) price until staff assigns it.
 */
final class PlaceSignUpByVat implements ShouldQueue
{
    public int $tries = 3;

    public function __construct(private readonly SignUps $signUps) {}

    public function handle(BusinessRequested $event): void
    {
        $this->signUps->placeByVat($event->customerId);
    }
}
