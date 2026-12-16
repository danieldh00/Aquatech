<?php

namespace App\Domains\Purchasing\Shipments\Transport;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\Shipments\Shipment;
use App\Domains\Purchasing\Shipments\ShipmentOrder;
use App\Domains\Stock\CostLayers;
use App\Domains\Stock\Freight\FreightConflict;
use App\Domains\Stock\Freight\FreightInvoices;
use App\Domains\Stock\StockLayer;
use App\Domains\Suppliers\SupplierDirectory;
use App\Domains\Webshop\SalesShipments\SalesShipment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transport orders of a shipment and the freight they cost (Melding: TAK-0088): makes, changes and deletes them, adds
 * up the freight of a shipment and puts it on the received goods of its orders (cost price, TAK-0018).
 */
final class TransportOrders
{
    public function __construct(private readonly SupplierDirectory $suppliers, private readonly FreightInvoices $freight) {}

    /**
     * @param  array<string, mixed>  $input  validated fields
     */
    public function create(Shipment $shipment, array $input, ?string $actorId): TransportOrder
    {
        $this->checkSupplier(is_string($input['supplier_id'] ?? null) ? $input['supplier_id'] : '');

        return DB::transaction(function () use ($shipment, $input, $actorId): TransportOrder {
            $order = new TransportOrder([...$input, 'shipment_id' => $shipment->id, 'number' => $this->nextNumber(), 'status' => TransportOrder::CONCEPT, 'kind' => TransportOrder::KIND_ORDER, 'created_by' => $actorId]);
            $order->save();

            return $order;
        });
    }

    /**
     * A transport order or a price request ("Prijsaanvraag, geen opdracht") to a carrier for a sales shipment (Melding:
     * TAK-0034). A price request starts as asked; the loading and delivery details default to the shipment's.
     *
     * @param  array<string, mixed>  $input  validated fields
     */
    public function createForSales(SalesShipment $shipment, array $input, ?string $actorId): TransportOrder
    {
        $this->checkSupplier(is_string($input['supplier_id'] ?? null) ? $input['supplier_id'] : '');
        if ($shipment->transport_mode === 'eigen') {
            throw ValidationException::withMessages(['supplier_id' => 'Bij eigen transport is geen transportopdracht of prijsaanvraag nodig.']);
        }
        $quote = ($input['kind'] ?? TransportOrder::KIND_ORDER) === TransportOrder::KIND_QUOTE;
        $rawAmount = $input['amount_cents'] ?? 0;
        $answered = is_numeric($rawAmount) && (int) $rawAmount > 0;
        $defaults = [
            'pickup_location' => $shipment->pickup_address,
            'delivery_to' => $shipment->delivery_address,
            'delivery_times' => $shipment->delivery_times,
        ];

        return DB::transaction(function () use ($shipment, $input, $actorId, $quote, $answered, $defaults): TransportOrder {
            $order = new TransportOrder([
                ...$defaults, ...$input, 'sales_shipment_id' => $shipment->id, 'shipment_id' => null, 'number' => $this->nextNumber(),
                'kind' => $quote ? TransportOrder::KIND_QUOTE : TransportOrder::KIND_ORDER,
                'status' => $quote ? ($answered ? TransportOrder::QUOTE_RECEIVED : TransportOrder::QUOTE_ASKED) : TransportOrder::CONCEPT, 'created_by' => $actorId,
            ]);
            $order->save();

            return $order;
        });
    }

    /**
     * Turns an answered price request into the real transport order with the agreed price; the other price requests of
     * the same shipment are closed as not chosen. The order starts as a concept, so the first mail goes out as an order.
     */
    public function convert(TransportOrder $order): TransportOrder
    {
        return DB::transaction(function () use ($order): TransportOrder {
            // Lock the shipment first so two conversions of one shipment run one after the other.
            if ($order->sales_shipment_id !== null) {
                SalesShipment::query()->lockForUpdate()->whereKey($order->sales_shipment_id)->first();
            }
            $locked = TransportOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->kind !== TransportOrder::KIND_QUOTE || $locked->status !== TransportOrder::QUOTE_RECEIVED || $locked->sales_shipment_id === null) {
                throw ValidationException::withMessages(['status' => 'Alleen een prijsaanvraag waarvan de prijs is ingevuld kan een opdracht worden.']);
            }
            TransportOrder::query()->where('sales_shipment_id', $locked->sales_shipment_id)->where('kind', TransportOrder::KIND_QUOTE)
                ->whereKeyNot($locked->id)->whereIn('status', [TransportOrder::QUOTE_ASKED, TransportOrder::QUOTE_RECEIVED])
                ->update(['status' => TransportOrder::QUOTE_NOT_CHOSEN]);
            $locked->forceFill(['kind' => TransportOrder::KIND_ORDER, 'status' => TransportOrder::CONCEPT, 'mail_sent_at' => null, 'mail_sent_to' => '', 'mail_sent_by' => null])->save();

            return $locked;
        });
    }

    /**
     * Changes an order. A sent order stays editable (a changed ETA is sent again); a cancelled one does not. Entering the
     * carrier's invoice amount makes a sent order `gefactureerd`; a concept stays a concept.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(TransportOrder $order, array $input): TransportOrder
    {
        if (in_array($order->status, [TransportOrder::CANCELLED, TransportOrder::QUOTE_NOT_CHOSEN], true)) {
            throw ValidationException::withMessages(['status' => 'Een geannuleerde transportopdracht of niet gekozen prijsaanvraag kan niet meer worden gewijzigd.']);
        }
        unset($input['kind']);
        if (is_string($input['supplier_id'] ?? null)) {
            $this->checkSupplier($input['supplier_id']);
        }
        $order->fill($input);
        // The carrier's answer to a price request: entering the price makes it received (a price of 0 takes it back).
        if ($order->kind === TransportOrder::KIND_QUOTE && array_key_exists('amount_cents', $input) && in_array($order->status, [TransportOrder::QUOTE_ASKED, TransportOrder::QUOTE_RECEIVED], true)) {
            $order->status = $order->amount_cents > 0 ? TransportOrder::QUOTE_RECEIVED : TransportOrder::QUOTE_ASKED;
        }
        if ($order->invoiced_cents !== null && $order->status === TransportOrder::SENT) {
            $order->status = TransportOrder::INVOICED;
        } elseif ($order->invoiced_cents === null && $order->status === TransportOrder::INVOICED) {
            $order->status = TransportOrder::SENT;
        }
        $order->save();

        return $order;
    }

    /** Only a concept that was never sent can be removed; send history stays, so cancel the rest. */
    public function delete(TransportOrder $order): void
    {
        if (! in_array($order->status, [TransportOrder::CONCEPT, TransportOrder::QUOTE_ASKED], true) || $order->mail_sent_at !== null) {
            throw ValidationException::withMessages(['status' => 'Alleen een concept dat nooit is verstuurd kan worden verwijderd; annuleer de opdracht.']);
        }
        $order->delete();
    }

    /**
     * The total freight of a shipment in cents and what the received goods carry already.
     *
     * @return array{total_cents: int, expected_cents: int, invoiced_cents: int, orders: int, received_layers: int, booked_cents: int}
     */
    public function summary(Shipment $shipment): array
    {
        $total = 0;
        $invoiced = 0;
        $count = 0;
        foreach (TransportOrder::query()->where('shipment_id', $shipment->id)->where('status', '!=', TransportOrder::CANCELLED)->get() as $order) {
            $count++;
            $total += $order->costCents();
            $invoiced += $order->invoiced_cents ?? 0;
        }
        $layers = 0;
        $booked = 0;
        foreach ($this->sources($shipment) as $source) {
            $part = $this->freight->summaryForSource($source);
            $layers += $part['layers'];
            $booked += $part['amount_cents'];
        }

        return ['total_cents' => $total, 'expected_cents' => $total - $invoiced, 'invoiced_cents' => $invoiced, 'orders' => $count, 'received_layers' => $layers, 'booked_cents' => $booked];
    }

    /**
     * Spreads the freight of the shipment over the goods received on its purchase orders, by the freight rules of
     * TAK-0018 (source `handmatig`). Layers that already carry a carrier invoice are left alone and their amount is taken off
     * the total. Refuses when nothing was received yet or everything is invoiced.
     *
     * @return array{layers: int, amount_cents: int}
     */
    public function applyFreight(Shipment $shipment): array
    {
        $total = $this->summary($shipment)['total_cents'];
        if ($total <= 0) {
            throw new FreightConflict('no_freight', 'Deze zending heeft nog geen vrachtkosten om te verdelen.');
        }
        $layerIds = [];
        foreach ($this->sources($shipment) as $source) {
            array_push($layerIds, ...$this->freight->layerIdsForSource($source));
        }

        return DB::transaction(function () use ($layerIds, $total): array {
            // Layers whose freight came from a real carrier invoice are never overwritten by this estimate; they keep
            // their amount and the rest is spread over the other layers. Read under the row locks that the write takes.
            $invoicedCents = 0;
            $open = [];
            foreach (StockLayer::query()->whereIn('id', $layerIds)->lockForUpdate()->get(['id', 'freight_cents', 'freight_source']) as $layer) {
                if ($layer->freight_source === CostLayers::INVOICE) {
                    $invoicedCents += $layer->freight_cents ?? 0;
                } else {
                    $open[] = $layer->id;
                }
            }
            if ($layerIds !== [] && $open === []) {
                throw new FreightConflict('already_invoiced', 'De vracht van deze zending is al op factuur verwerkt; er blijft niets over om te verdelen.');
            }
            $remainder = max(0, $total - $invoicedCents);
            $this->freight->applyManual($open, $remainder);

            return ['layers' => count($open), 'amount_cents' => $remainder];
        });
    }

    /**
     * The stock sources (`inkoop:<number>`) of the purchase orders of a shipment.
     *
     * @return list<string>
     */
    private function sources(Shipment $shipment): array
    {
        $orderIds = ShipmentOrder::query()->where('shipment_id', $shipment->id)->pluck('order_id')->all();

        $sources = [];
        foreach (PurchaseOrder::query()->whereIn('id', $orderIds)->orderBy('number')->pluck('number') as $number) {
            if (is_string($number)) {
                $sources[] = 'inkoop:'.$number;
            }
        }

        return $sources;
    }

    /** The next number TO<year>-0001; an advisory lock keeps two orders at the same moment apart. */
    public function nextNumber(): string
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['transport-order-number']);
        $prefix = 'TO'.now('Europe/Amsterdam')->format('Y').'-';
        $last = TransportOrder::query()->where('number', 'like', $prefix.'%')->orderByDesc('number')->value('number');
        $sequence = is_string($last) ? (int) substr($last, strlen($prefix)) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    /** The carrier must exist (here) and not be archived. */
    private function checkSupplier(string $supplierId): void
    {
        $supplier = $this->suppliers->contact($supplierId);
        if ($supplier === null || $supplier['archived']) {
            throw ValidationException::withMessages(['supplier_id' => 'Deze transporteur bestaat niet of is gearchiveerd.']);
        }
    }
}
