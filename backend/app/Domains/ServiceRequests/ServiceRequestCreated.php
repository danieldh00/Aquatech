<?php

namespace App\Domains\ServiceRequests;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A customer filed a new melding in the portal (Melding: TAK-0146). Dispatched after it is saved; the push
 * notifications listen to it. Carries what the notification shows.
 */
final class ServiceRequestCreated
{
    use Dispatchable;

    public function __construct(
        public readonly string $serviceRequestId,
        public readonly string $number,
        public readonly string $subject,
        public readonly bool $urgent,
    ) {}
}
