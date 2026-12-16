<?php

namespace App\Domains\Purchasing\Shipments\Transport\Units;

use App\Domains\Purchasing\Shipments\Transport\TransportOrder;

/**
 * No limits: used as long as no carrier link gives them (Melding: TAK-0035).
 */
final class NoCarrierLimits implements CarrierLimits
{
    public function for(TransportOrder $order): array
    {
        return ShipmentUnits::noLimits();
    }
}
