<?php

namespace App\Domains\Purchasing\Shipments\Transport\Go;

use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use App\Domains\Purchasing\Shipments\Transport\Units\CarrierLimits;
use App\Domains\Purchasing\Shipments\Transport\Units\ShipmentUnits;

/**
 * The limits per collo for a transport order that goes with GO! Express (Melding: TAK-0035): those of its service in
 * Beheer > Koppelingen. Any other carrier has no limits here.
 */
final class GoLimits implements CarrierLimits
{
    public function __construct(private readonly GoSettings $settings) {}

    public function for(TransportOrder $order): array
    {
        if (! $this->settings->isGo($order->supplier_id)) {
            return ShipmentUnits::noLimits();
        }
        $service = $this->settings->service(self::serviceKey($order));

        return [
            'max_girth_mm' => $service['max_girth_mm'],
            'max_length_mm' => $service['max_length_mm'],
            'max_weight_grams' => $service['max_weight_grams'],
            'max_pallet_weight_grams' => $service['max_pallet_weight_grams'],
        ];
    }

    /** The GO! service of an order: the one it was registered with, else its service text when that names one. */
    public static function serviceKey(TransportOrder $order): string
    {
        if ($order->carrier_service !== '') {
            return $order->carrier_service;
        }
        $text = mb_strtolower(trim($order->service));
        foreach (GoSettings::SERVICES as $key => $service) {
            if ($text === $key || $text === mb_strtolower($service['label'])) {
                return $key;
            }
        }

        return '';
    }
}
