<?php

namespace App\Domains\Purchasing\Shipments\Transport\Go;

use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use App\Domains\Purchasing\Shipments\Transport\Units\CarrierLimits;
use App\Domains\Purchasing\Shipments\Transport\Units\ShipmentUnits;
use App\Domains\Webshop\SalesShipments\SalesShipment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Transport orders with GO! Express (Melding: TAK-0035): what the form starts with, registering (units, addresses and
 * pickup to GO!, waybill number and label back), the label, and cancelling until two hours before pickup. A unit
 * above the limits of the service needs an explicit confirmation; an error of GO! registers nothing.
 *
 * @phpstan-import-type GoAddress from GoSettings
 * @phpstan-import-type Unit from ShipmentUnits
 *
 * @phpstan-type Registration array{service: string, pickup_on: string, pickup_from: string, pickup_to: string, instructions: string, consignor: GoAddress, consignee: GoAddress}
 */
final class GoShipments
{
    /** GO! cancels until this many hours before the pickup window opens. */
    public const int CANCEL_HOURS = 2;

    public function __construct(private readonly GoSettings $settings, private readonly GoClient $client, private readonly CarrierLimits $limits) {}

    /**
     * The GO! state of a transport order for the screen, with what the form starts with.
     *
     * @return array<string, mixed>
     */
    public function view(TransportOrder $order): array
    {
        $isGo = $this->settings->isGo($order->supplier_id);
        $config = $this->settings->config();

        return [
            'go' => $isGo,
            'ready' => $isGo && $this->settings->ready(),
            'test' => $config['test'],
            'reference' => $order->carrier_reference,
            'registered_at' => $order->carrier_registered_at?->toIso8601String(),
            'service' => $order->carrier_service !== '' ? $order->carrier_service : (GoLimits::serviceKey($order) !== '' ? GoLimits::serviceKey($order) : $config['default_service']),
            'services' => array_map(static fn (array $service): array => ['key' => $service['key'], 'label' => $service['label']], $config['services']),
            'pickup_on' => $order->carrier_pickup_on?->toDateString(),
            'pickup_from' => $order->carrier_pickup_from !== '' ? $order->carrier_pickup_from : $config['pickup_from'],
            'pickup_to' => $order->carrier_pickup_to !== '' ? $order->carrier_pickup_to : $config['pickup_to'],
            'status' => $order->carrier_status,
            'status_text' => $order->carrier_status_text,
            'status_at' => $order->carrier_status_at?->toIso8601String(),
            'has_label' => $order->carrier_label !== null,
            'cancellable' => $this->cancellable($order),
            'tracking_url' => $order->carrier_reference === '' ? null : self::trackingUrl($order->carrier_reference),
            'defaults' => $isGo && $order->carrier_reference === '' ? $this->defaults($order) : null,
        ];
    }

    /** The public Track & Trace page of GO! for a waybill. */
    public static function trackingUrl(string $reference): string
    {
        return 'https://www.general-overnight.com/nld_nl/track-trace.html?reference='.rawurlencode($reference);
    }

    /**
     * Registers a transport order with GO!. Refuses a second registration, units without measures or weight, and units
     * above the limits of the service unless `$confirmOversize`.
     *
     * @param  Registration  $input
     *
     * @throws GoError
     */
    public function register(TransportOrder $order, array $input, bool $confirmOversize): TransportOrder
    {
        if (! $this->settings->isGo($order->supplier_id)) {
            throw new GoError('Deze transportopdracht gaat niet met GO! Express.');
        }
        if (! $this->settings->ready()) {
            throw new GoError('De GO!-koppeling is nog niet klaar. Vul nog in: '.implode(', ', $this->settings->missing()).'.');
        }
        if (in_array($order->status, [TransportOrder::CANCELLED, TransportOrder::QUOTE_NOT_CHOSEN], true) || $order->kind !== TransportOrder::KIND_ORDER) {
            throw new GoError('Alleen een transportopdracht die niet is geannuleerd kan bij GO! worden aangemeld.');
        }
        $units = ShipmentUnits::clean($order->units ?? []);
        $packages = self::packages($units);
        if ($packages === null) {
            throw new GoError('Vul eerst de zendingseenheden in, elk met lengte, breedte, hoogte en gewicht.');
        }
        $service = $this->settings->service($input['service']);
        $limits = $this->limits->for(tap(clone $order, static function (TransportOrder $copy) use ($service): void {
            $copy->carrier_service = $service['key'];
        }));
        $problems = ShipmentUnits::check($units, $limits);
        if ($problems !== [] && ! $confirmOversize) {
            throw new GoError('Te groot voor '.$service['label'].': '.implode(' ', array_column($problems, 'message')).' Bevestig om toch aan te melden.', 409, 'go_oversize');
        }

        // One registration at a time per order, so a double click never registers twice at GO!.
        Cache::lock('go-register:'.$order->id, 60)->block(5, function () use ($order, $input, $service, $packages, $units): void {
            $order->refresh();
            if ($order->carrier_reference !== '') {
                throw new GoError('Deze transportopdracht is al aangemeld bij GO! ('.$order->carrier_reference.').', 409, 'go_registered');
            }
            $pickup = CarbonImmutable::createFromFormat('Y-m-d', $input['pickup_on'], 'Europe/Amsterdam');
            $result = $this->client->create([
                'reference' => $order->number,
                'service_code' => $service['code'],
                'pickup_on' => $pickup instanceof CarbonImmutable ? $pickup->format('d.m.Y') : $input['pickup_on'],
                'pickup_from' => $input['pickup_from'],
                'pickup_to' => $input['pickup_to'],
                'contents' => implode(', ', array_filter(array_column($units, 'contents'))) ?: 'Goederen',
                'consignor' => $input['consignor'],
                'consignee' => $input['consignee'],
                'packages' => $packages,
                'instructions' => $input['instructions'],
            ]);

            // GO! has booked the shipment now. Losing the waybill here would let a retry book it twice, so the save is
            // tried twice and the waybill goes to the log first.
            Log::info('GO! registered a transport order', ['number' => $order->number, 'reference' => $result['reference']]);
            $values = [
                'carrier_reference' => mb_substr($result['reference'], 0, 40),
                'carrier_service' => $service['key'],
                'carrier_pickup_on' => $input['pickup_on'],
                'carrier_pickup_from' => $input['pickup_from'],
                'carrier_pickup_to' => $input['pickup_to'],
                'carrier_registered_at' => now(),
                'carrier_status' => 'aangemeld',
                'carrier_status_text' => 'Aangemeld bij GO!',
                'carrier_status_at' => now(),
                'carrier_label' => $result['label_pdf'] === null ? null : Crypt::encryptString(base64_encode($result['label_pdf'])),
                'status' => $order->status === TransportOrder::CONCEPT ? TransportOrder::SENT : $order->status,
            ];
            try {
                retry(2, static fn () => $order->forceFill($values)->save(), 200);
            } catch (Throwable $error) {
                Log::error('GO! registration could not be stored', ['number' => $order->number, 'reference' => $result['reference'], 'error' => $error->getMessage()]);
                throw new GoError('GO! heeft de zending aangemeld (vrachtbrief '.$result['reference'].'), maar opslaan is mislukt. Meld niet opnieuw aan; neem contact op met de beheerder.', 500, 'go_not_stored');
            }
        });

        return $order;
    }

    /** The label PDF, or null when GO! gave none. */
    public function label(TransportOrder $order): ?string
    {
        if ($order->carrier_label === null) {
            return null;
        }
        $pdf = base64_decode(Crypt::decryptString($order->carrier_label), true);

        return is_string($pdf) ? $pdf : null;
    }

    /**
     * Cancels the order at GO! and here.
     *
     * @throws GoError
     */
    public function cancel(TransportOrder $order): TransportOrder
    {
        if ($order->carrier_reference === '') {
            throw new GoError('Deze transportopdracht is niet aangemeld bij GO!.');
        }
        if (! $this->cancellable($order)) {
            throw new GoError('Annuleren bij GO! kan tot '.self::CANCEL_HOURS.' uur voor het ophalen. Bel GO! om de zending nog te stoppen.', 409, 'go_too_late');
        }
        $this->client->cancel($order->carrier_reference);
        $order->forceFill(['status' => TransportOrder::CANCELLED, 'carrier_status' => 'geannuleerd', 'carrier_status_text' => 'Geannuleerd bij GO!', 'carrier_status_at' => now()])->save();

        return $order;
    }

    /** A registered, not cancelled order whose pickup window opens more than two hours from now. */
    public function cancellable(TransportOrder $order): bool
    {
        if ($order->carrier_reference === '' || $order->status === TransportOrder::CANCELLED || $order->carrier_pickup_on === null) {
            return false;
        }
        $from = preg_match('/^\d{2}:\d{2}$/', $order->carrier_pickup_from) === 1 ? $order->carrier_pickup_from : '00:00';
        $opens = CarbonImmutable::parse($order->carrier_pickup_on->toDateString().' '.$from, 'Europe/Amsterdam');

        return CarbonImmutable::now('Europe/Amsterdam')->addHours(self::CANCEL_HOURS)->lessThan($opens);
    }

    /**
     * What the form starts with: our address and the other party read from the order, the next working day.
     *
     * @return Registration
     */
    private function defaults(TransportOrder $order): array
    {
        $config = $this->settings->config();
        $ours = $config['address'];
        $day = CarbonImmutable::now('Europe/Amsterdam')->addWeekday();
        if ($order->sales_shipment_id !== null) {
            $shipment = SalesShipment::query()->find($order->sales_shipment_id);
            $consignee = AddressText::parse($order->delivery_to !== '' ? $order->delivery_to : ($shipment->delivery_address ?? ''), $shipment->contact_name ?? '', $shipment->contact_phone ?? '');
            $consignor = $ours;
        } else {
            $consignor = AddressText::parse($order->pickup_location);
            $consignee = $ours;
        }

        return [
            'service' => GoLimits::serviceKey($order) !== '' ? GoLimits::serviceKey($order) : $config['default_service'],
            'pickup_on' => $day->toDateString(),
            'pickup_from' => $config['pickup_from'],
            'pickup_to' => $config['pickup_to'],
            'instructions' => '',
            'consignor' => $consignor,
            'consignee' => $consignee,
        ];
    }

    /**
     * The packages for GO!: one per piece (a unit with quantity 3 is three packages), measures in whole cm. Null when a
     * unit lacks a measure or a weight.
     *
     * @param  list<Unit>  $units
     * @return list<array{length_cm: int, width_cm: int, height_cm: int, weight_grams: int}>|null
     */
    private static function packages(array $units): ?array
    {
        if ($units === []) {
            return null;
        }
        $packages = [];
        foreach ($units as $unit) {
            if ($unit['length_mm'] === null || $unit['width_mm'] === null || $unit['height_mm'] === null || $unit['weight_grams'] === null) {
                return null;
            }
            for ($i = 0; $i < $unit['quantity']; $i++) {
                $packages[] = [
                    'length_cm' => (int) ceil($unit['length_mm'] / 10), 'width_cm' => (int) ceil($unit['width_mm'] / 10),
                    'height_cm' => (int) ceil($unit['height_mm'] / 10), 'weight_grams' => $unit['weight_grams'],
                ];
            }
        }

        return $packages;
    }
}
