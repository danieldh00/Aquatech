<?php

namespace App\Domains\Webshop\Returns;

use App\Domains\Orderpick\Shipments;
use App\Domains\Webshop\SalesShipments\SalesShipment;
use Carbon\CarbonImmutable;

/**
 * When the customer received an order (Melding: TAK-0370). Own transport registers the delivery; a carrier parcel does
 * not, then the shipping date plus the margin counts. With more deliveries the last one counts, so the cooling-off
 * period never starts too early.
 */
final class OrderReceipt
{
    public function __construct(private readonly ReturnOptions $options) {}

    /**
     * The day of receipt, or null while nothing was shipped.
     */
    public function receivedOn(string $orderId): ?CarbonImmutable
    {
        $shippedAt = Shipments::lastShippedAt($orderId);
        if ($shippedAt === null) {
            return null;
        }
        $deliveries = SalesShipment::query()->select(['status', 'delivered_at'])->where('web_order_id', $orderId)
            ->where('status', '!=', SalesShipment::CANCELLED)->get();
        $allDelivered = $deliveries->isNotEmpty() && $deliveries->every(static fn (SalesShipment $delivery): bool => $delivery->delivered_at !== null);
        $deliveredAt = $allDelivered ? $deliveries->max('delivered_at') : null;
        // A parcel that left after that delivery has no known receipt: the margin applies.
        if ($deliveredAt instanceof CarbonImmutable && $deliveredAt->greaterThanOrEqualTo($shippedAt)) {
            return $deliveredAt->setTimezone('Europe/Amsterdam')->startOfDay();
        }

        return $shippedAt->setTimezone('Europe/Amsterdam')->startOfDay()->addDays($this->options->all()['receipt_days']);
    }

    /**
     * The end of the cooling-off period: the last moment of the last day, counted from the day after receipt.
     */
    public function coolingOffUntil(string $orderId): ?CarbonImmutable
    {
        return $this->receivedOn($orderId)?->addDays($this->options->coolingOffDays())->endOfDay();
    }
}
