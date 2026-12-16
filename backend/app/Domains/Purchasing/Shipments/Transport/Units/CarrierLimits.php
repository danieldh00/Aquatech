<?php

namespace App\Domains\Purchasing\Shipments\Transport\Units;

<<<<<<< HEAD
use App\Domains\Purchasing\Shipments\Transport\Go\GoLimits;
=======
>>>>>>> origin/master
use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use Illuminate\Container\Attributes\Bind;

/**
 * The size and weight limits per collo of the service a transport order goes with (Melding: TAK-0035). A carrier
 * link (GO! Express) gives its limits from Beheer > Koppelingen; without a link nothing is checked.
 *
 * @phpstan-import-type Limits from ShipmentUnits
 */
<<<<<<< HEAD
#[Bind(GoLimits::class)]
=======
#[Bind(NoCarrierLimits::class)]
>>>>>>> origin/master
interface CarrierLimits
{
    /**
     * @return Limits
     */
    public function for(TransportOrder $order): array;
}
