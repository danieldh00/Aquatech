<?php

namespace App\Domains\Webshop\SalesShipments;

use App\Domains\Audit\AuditLog;
use App\Domains\Orderpick\GoLabels;
use App\Domains\Orderpick\PickOrder;
use App\Domains\Orderpick\ShipmentRefused;
use App\Domains\Purchasing\Shipments\Transport\Go\GoError;
use App\Domains\Purchasing\Shipments\Transport\Go\GoSettings;
use App\Domains\Purchasing\Shipments\Transport\Go\GoShipments;
use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use App\Domains\Purchasing\Shipments\Transport\TransportOrders;
use App\Domains\Purchasing\Shipments\Transport\Units\CarrierLimits;
use App\Domains\Purchasing\Shipments\Transport\Units\ShipmentUnits;
use App\Domains\Purchasing\Shipments\Transport\Units\UnitProposal;
use App\Domains\Webshop\Orders\WebOrder;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * The GO! label step of the orderpick app (Melding: TAK-0042). One order gets one sales shipment (TAK-0034) with one GO!
 * transport order (TAK-0035): made on the first "Label maken", with the colli proposed from the picked pieces and the
 * addresses, service and pickup day that GO! starts with in Beheer. Registering uses GoShipments, so the parked booking,
 * the pending mark and the oversize confirmation all work as on the transport order screen.
 *
 * @phpstan-import-type Registration from GoShipments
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

        return ! $order->pickup() && $order->shippingMethod !== 'eigen' && $supplier !== null && $this->settings->isGo($supplier) && $this->settings->ready();
    }

    public function state(PickOrder $order): array
    {
        $transport = $this->existing($order->id);

        return $this->view($transport);
    }

    public function prepare(PickOrder $order, array $quantities, string $actorId): array
    {
        $this->requireReady($order);
        $transport = $this->ensure($order, $actorId);
        if ($transport->carrier_reference !== '') {
            return $this->view($transport);
        }
        $result = $this->proposal->for($transport, $quantities);
        $warnings = ShipmentUnits::check($result['units'], $this->limits->for($transport));

        return [...$this->view($transport), 'units' => $result['units'], 'missing' => $result['missing'], 'warnings' => $warnings];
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
        $this->requireReady($order);
        $transport = $this->ensure($order, $actorId);
        if ($transport->carrier_reference !== '') {
            return $this->view($transport);
        }
        $clean = ShipmentUnits::clean($units);
        $transport->forceFill(['units' => $clean])->save();
        /** @var Registration|null $defaults */
        $defaults = $this->go->view($transport)['defaults'];
        if ($defaults === null) {
            return $this->view($transport);
        }
        $problem = self::addressProblem($defaults['consignee']);
        if ($problem !== null) {
            throw new ShipmentRefused(422, 'go_failed', message: 'Het afleveradres is niet compleet ('.$problem.'). Maak de zending af vanuit de bestelling op de pc.');
        }
        try {
            $this->go->register($transport, $defaults, $confirmOversize, $confirmPending);
        } catch (GoError $error) {
            throw new ShipmentRefused(in_array($error->status, [409, 500], true) ? $error->status : 422, 'go_failed', ['go_code' => $error->reason], message: $error->getMessage());
        }
        $this->audit->record('orderpick.go_label', $actorId, ['order' => $order->number, 'reference' => $transport->carrier_reference]);

        return $this->view($transport);
    }

    public function label(PickOrder $order): ?string
    {
        $transport = $this->existing($order->id);

        return $transport === null ? null : $this->go->label($transport);
    }

    /**
     * The transport order of the order at GO!, or null when none was made yet. A cancelled one does not count.
     */
    private function existing(string $webOrderId): ?TransportOrder
    {
        $shipment = SalesShipment::query()->where('web_order_id', $webOrderId)->where('status', '!=', SalesShipment::CANCELLED)->orderBy('created_at')->first();
        if ($shipment === null) {
            return null;
        }

        return TransportOrder::query()->where('sales_shipment_id', $shipment->id)->where('kind', TransportOrder::KIND_ORDER)
            ->whereNotIn('status', [TransportOrder::CANCELLED, TransportOrder::QUOTE_NOT_CHOSEN])->orderBy('created_at')->first();
    }

    /**
     * The sales shipment and transport order of the order; made when missing, one at a time per order so a double tap
     * never makes two.
     */
    private function ensure(PickOrder $order, string $actorId): TransportOrder
    {
        try {
            /** @var TransportOrder $transport */
            $transport = Cache::lock('orderpick-go:'.$order->id, 30)->block(5, function () use ($order, $actorId): TransportOrder {
                $existing = $this->existing($order->id);
                if ($existing !== null) {
                    return $existing;
                }
                $webOrder = WebOrder::query()->find($order->id) ?? throw new ShipmentRefused(404, 'not_found');
                $shipment = SalesShipment::query()->where('web_order_id', $order->id)->where('status', '!=', SalesShipment::CANCELLED)->orderBy('created_at')->first()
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
     * @throws ShipmentRefused
     */
    private function requireReady(PickOrder $order): void
    {
        if ($order->pickedAt === null) {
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
     * @return array<string, mixed>
     */
    private function view(?TransportOrder $transport): array
    {
        if ($transport === null || $transport->carrier_reference === '') {
            return ['registered' => false, 'reference' => '', 'has_label' => false, 'tracking_url' => null, 'status_text' => $transport === null ? '' : $transport->carrier_status_text, 'pending' => $transport?->carrier_status === GoShipments::PENDING];
        }

        return [
            'registered' => true, 'reference' => $transport->carrier_reference, 'has_label' => $transport->carrier_label !== null,
            'tracking_url' => GoShipments::trackingUrl($transport->carrier_reference), 'status_text' => $transport->carrier_status_text, 'pending' => false,
            'pickup_on' => $transport->carrier_pickup_on?->toDateString(),
        ];
    }
}
