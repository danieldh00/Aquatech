<?php

namespace App\Domains\Klanten;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A webshop customer asked for a business account with a VAT number (registration or account page, ADR 0092).
 * Dispatched after the commit; Prijsafspraken checks the number with VIES and, when it is valid, places the customer
 * in group Basis (ADR 0150).
 */
final class BusinessRequested
{
    use Dispatchable;

    public function __construct(public readonly string $customerId) {}
}
