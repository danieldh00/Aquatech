<?php

namespace App\Domains\PriceAgreements\Listeners;

use App\Domains\Klanten\BusinessRequested;
use App\Domains\PriceAgreements\SignUps;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * A new business sign-up with a VAT number gets its VIES check in the background (ADR 0150, Melding: TAK-0043), so
 * staff sees the result in Klanten > Nieuwe aanmeldingen. The customer keeps the normal (private) price until staff
 * places it: a valid number alone never grants business prices.
 */
final class PlaceSignUpByVat implements ShouldQueue
{
    public int $tries = 3;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    public function __construct(private readonly SignUps $signUps) {}

    public function handle(BusinessRequested $event): void
    {
        $this->signUps->placeByVat($event->customerId);
    }
}
