<?php

namespace App\Domains\Webshop\SalesShipments;

use App\Domains\Audit\AuditLog;
use App\Domains\Orderpick\GoLabels;
use App\Domains\Orderpick\PickOrder;
use App\Domains\Orderpick\ShipmentRefused;
use App\Domains\Orderpick\Shipments;
use App\Domains\Purchasing\Shipments\Transport\Go\GoError;
use App\Domains\Purchasing\Shipments\Transport\Go\GoSettings;
use App\Domains\Purchasing\Shipments\Transport\Go\GoShipments;
use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use App\Domains\Purchasing\Shipments\Transport\TransportOrders;
use App\Domains\Purchasing\Shipments\Transport\Units\CarrierLimits;
use App\Domains\Purchasing\Shipments\Transport\Units\ShipmentUnits;
use App\Domains\Purchasing\Shipments\Transport\Units\UnitProposal;
use App\Domains\Webshop\Orders\WebOrder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * The GO! label step of the orderpick app (Melding: TAK-0042). One delivery gets one sales shipment (TAK-0034) with one
 * GO! transport order (TAK-0035): made on the first "Label maken", with the colli proposed from the picked pieces and the
 * addresses, service and pickup day that GO! starts with in Beheer. Registering uses GoShipments, so the parked booking,
 * the pending mark and the oversize confirmation all work as on the transport order screen.
 *
 * Every delivery has its own label (Melding: TAK-0530): while the rest of an order is picked the booking of an earlier delivery does
 * not count, and after "Order gepickt" the label can still be made for that last shipment.
 *
 * @phpstan-import-type Registration from GoShipments
 *
 * @phpstan-type Delivery array{shipped: array{id: string, number: int, tracking_code: string, lines: array<string, int>}|null, since: CarbonImmutable|null, codes: list<string>}
 */
final class GoOrderLabels implements GoLabels
{
    public function __construct(
        private readonly GoSettings $settings,
        private readonly GoShipments $go,
        private readonly SalesShipments $shipments,
        private readonly TransportOrders $transportOrders,
        private readonly UnitProposal $proposal,
        private readonly CarrierLimits $limits,
        private readonly AuditLog $audit,
    ) {}

    public function available(PickOrder $order): bool
    {
        $supplier = $this->settings->config()['supplier_id'];

        if ($order->pickup() || $order->shippingMethod === 'eigen' || $supplier === null || ! $this->settings->isGo($supplier) || ! $this->settings->ready()) {
            return false;
        }
        $delivery = self::delivery($order);

        // A shipment with another tracking code already went out in another way.
        return ($delivery['shipped']['tracking_code'] ?? '') === '' || ($this->existing($order->id, $delivery)->carrier_reference ?? '') !== '';
    }

    public function state(PickOrder $order): array
    {
        $delivery = self::delivery($order);

        return $this->view($this->existing($order->id, $delivery), $delivery);
    }

    public function prepare(PickOrder $order, array $quantities, string $actorId): array
    {
        $delivery = self::delivery($order);
        $this->requireReady($order, $delivery);
        $transport = $this->ensure($order, $delivery, $actorId);
        if ($transport->carrier_reference !== '') {
            return $this->view($transport, $delivery);
        }
        $result = $this->proposal->for($transport, $delivery['shipped']['lines'] ?? $quantities);
        $warnings = ShipmentUnits::check($result['units'], $this->limits->for($transport));

        return [...$this->view($transport, $delivery), 'units' => $result['units'], 'missing' => $result['missing'], 'warnings' => $warnings];
    }

    public function register(PickOrder $order, array $units, bool $confirmOversize, bool $confirmPending, string $actorId): array
    {
        try {
            // One registration at a time per order (a double tap), like the label lock of DPD.
            /** @var array<string, mixed> $state */
            $state = Cache::lock('orderpick-go-register:'.$order->id, 60)->block(5, fn (): array => $this->registerLocked($order, $units, $confirmOversize, $confirmPending, $actorId));

            return $state;
        } catch (LockTimeoutException) {
            throw new ShipmentRefused(409, 'go_busy');
        }
    }

    /**
     * @param  list<array<string, mixed>>  $units
     * @return array<string, mixed>
     */
    private function registerLocked(PickOrder $order, array $units, bool $confirmOversize, bool $confirmPending, string $actorId): array
    {
        $delivery = self::delivery($order);
        $this->requireReady($order, $delivery);
        $transport = $this->ensure($order, $delivery, $actorId);
        if ($transport->carrier_reference !== '') {
            return $this->view($transport, $delivery);
        }
        $clean = ShipmentUnits::clean($units);
        $transport->forceFill(['units' => $clean])->save();
        /** @var Registration|null $defaults */
        $defaults = $this->go->view($transport)['defaults'];
        if ($defaults === null) {
            return $this->view($transport, $delivery);
        }
        $problem = self::addressProblem($defaults['consignee']);
        if ($problem !== null) {
            throw new ShipmentRefused(422, 'go_failed', message: 'Het afleveradres is niet compleet ('.$problem.'). Maak de zending af vanuit de bestelling op de pc.');
        }
        try {
            $this->go->register($transport, $defaults, $confirmOversize, $confirmPending);
        } catch (GoError $error) {
            // The screen asks for a confirmation on these two; the rest is only a message.
            $code = in_array($error->reason, ['go_oversize', 'go_pending'], true) ? $error->reason : 'go_failed';
            throw new ShipmentRefused(in_array($error->status, [409, 500], true) ? $error->status : 422, $code, ['go_code' => $error->reason], message: $error->getMessage());
        }
        if ($delivery['shipped'] !== null) {
            // The shipment left without a code: the waybill is its tracking code, also in the shipping mail that is still to be sent.
            Shipments::fillTracking($delivery['shipped']['id'], $transport->carrier_reference);
        }
        $this->audit->record('orderpick.go_label', $actorId, ['order' => $order->number, 'reference' => $transport->carrier_reference]);

        return $this->view($transport, $delivery);
    }

    public function settle(PickOrder $order, ?string $nextTrackingCode = null): void
    {
        $delivery = self::delivery($order);
        if (($delivery['shipped']['tracking_code'] ?? null) !== '') {
            return;
        }
        $reference = $this->existing($order->id, $delivery)->carrier_reference ?? '';
        if ($reference !== '' && $reference !== $nextTrackingCode) {
            Shipments::fillTracking($delivery['shipped']['id'], $reference);
        }
    }

    public function label(PickOrder $order): ?string
    {
        $transport = $this->existing($order->id, self::delivery($order));

        return $transport === null ? null : $this->go->label($transport);
    }

    /**
     * Which delivery the label is for. While an order is being picked that is the next shipment; once the round is shipped it is
     * the last shipment. `since` and `codes` are the end and the tracking codes of the deliveries before it.
     *
     * @return Delivery
     */
    private static function delivery(PickOrder $order): array
    {
        $shipments = Shipments::perOrder([$order->id])[$order->id] ?? [];
        $last = array_last($shipments);
        $shipped = $last !== null && (! $order->pickable || $order->pickingStartedAt === null || $last['at']->greaterThanOrEqualTo($order->pickingStartedAt));
        $earlier = $shipped ? array_slice($shipments, 0, -1) : $shipments;

        return [
            'shipped' => $shipped ? ['id' => $last['id'], 'number' => $last['number'], 'tracking_code' => $last['tracking_code'], 'lines' => $last['lines']] : null,
            'since' => array_last($earlier)['at'] ?? null,
            'codes' => array_values(array_filter(array_column($earlier, 'tracking_code'))),
        ];
    }

    /**
     * The transport order of this delivery at GO!, or null when none was made yet. A cancelled one does not count, and neither
     * does one that went with an earlier delivery.
     *
     * @param  Delivery  $delivery
     */
    private function existing(string $webOrderId, array $delivery): ?TransportOrder
    {
        $shipments = SalesShipment::query()->where('web_order_id', $webOrderId)->where('status', '!=', SalesShipment::CANCELLED)->orderBy('created_at')->pluck('status', 'id');
        if ($shipments->isEmpty()) {
            return null;
        }
        $open = [];
        foreach (self::transports()->whereIn('sales_shipment_id', $shipments->keys())->orderBy('created_at')->get() as $transport) {
            $sentAt = $transport->carrier_registered_at ?? $transport->carrier_status_at;
            $earlier = $delivery['since'] !== null && $sentAt?->lessThanOrEqualTo($delivery['since']) === true;
            if ($transport->carrier_reference !== '') {
                if (! $earlier && ! in_array($transport->carrier_reference, $delivery['codes'], true)) {
                    return $transport;
                }
            } elseif (! $earlier && ($delivery['since'] === null || $shipments[$transport->sales_shipment_id] !== SalesShipment::DELIVERED)) {
                $open[] = $transport;
            }
        }

        return $open[0] ?? null;
    }

    /**
     * @return Builder<TransportOrder>
     */
    private static function transports(): Builder
    {
        return TransportOrder::query()->where('kind', TransportOrder::KIND_ORDER)->whereNotIn('status', [TransportOrder::CANCELLED, TransportOrder::QUOTE_NOT_CHOSEN]);
    }

    /**
     * The sales shipment and transport order of the delivery; made when missing, one at a time per order so a double tap
     * never makes two.
     *
     * @param  Delivery  $delivery
     */
    private function ensure(PickOrder $order, array $delivery, string $actorId): TransportOrder
    {
        try {
            /** @var TransportOrder $transport */
            $transport = Cache::lock('orderpick-go:'.$order->id, 30)->block(5, function () use ($order, $delivery, $actorId): TransportOrder {
                $existing = $this->existing($order->id, $delivery);
                if ($existing !== null) {
                    return $existing;
                }
                $webOrder = WebOrder::query()->find($order->id) ?? throw new ShipmentRefused(404, 'not_found');
                // A sales shipment without transport yet, never the one of an earlier delivery.
                $shipment = SalesShipment::query()->where('web_order_id', $order->id)->whereNotIn('status', [SalesShipment::CANCELLED, SalesShipment::DELIVERED])
                    ->whereNotIn('id', self::transports()->select('sales_shipment_id')->whereNotNull('sales_shipment_id'))->orderBy('created_at')->first()
                    ?? $this->shipments->create($webOrder, null, ['transport_mode' => 'transporteur'], $actorId);

                return $this->transportOrders->createForSales($shipment, ['supplier_id' => $this->settings->config()['supplier_id'], 'kind' => TransportOrder::KIND_ORDER], $actorId);
            });

            // Read back so the column defaults (an empty carrier reference) are on the model.
            return $transport->refresh();
        } catch (LockTimeoutException) {
            throw new ShipmentRefused(409, 'go_busy');
        }
    }

    /**
     * @param  Delivery  $delivery
     *
     * @throws ShipmentRefused
     */
    private function requireReady(PickOrder $order, array $delivery): void
    {
        if ($order->pickedAt === null && $delivery['shipped'] === null) {
            throw new ShipmentRefused(409, 'go_not_picked');
        }
        if (! $this->available($order)) {
            throw new ShipmentRefused(409, 'go_not_available');
        }
    }

    /**
     * Which part of a delivery address GO! cannot take, or null when it is complete.
     *
     * @param  array<string, string>  $address
     */
    private static function addressProblem(array $address): ?string
    {
        $names = ['name' => 'naam', 'street' => 'straat', 'house_number' => 'huisnummer', 'postcode' => 'postcode', 'city' => 'plaats'];
        foreach ($names as $key => $label) {
            if (trim($address[$key] ?? '') === '') {
                return $label.' ontbreekt';
            }
        }

        return null;
    }

    /**
     * @param  Delivery  $delivery
     * @return array<string, mixed>
     */
    private function view(?TransportOrder $transport, array $delivery): array
    {
        // The shipment the label is for once it has left; null while the pieces are still being picked.
        $shipment = $delivery['shipped']['number'] ?? null;
        if ($transport === null || $transport->carrier_reference === '') {
            return ['registered' => false, 'reference' => '', 'has_label' => false, 'tracking_url' => null, 'status_text' => $transport === null ? '' : $transport->carrier_status_text, 'pending' => $transport?->carrier_status === GoShipments::PENDING, 'shipment' => $shipment];
        }

        return [
            'registered' => true, 'reference' => $transport->carrier_reference, 'has_label' => $transport->carrier_label !== null,
            'tracking_url' => GoShipments::trackingUrl($transport->carrier_reference), 'status_text' => $transport->carrier_status_text, 'pending' => false, 'shipment' => $shipment,
            'pickup_on' => $transport->carrier_pickup_on?->toDateString(),
        ];
    }
}
