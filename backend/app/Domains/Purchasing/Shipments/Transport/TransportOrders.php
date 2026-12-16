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
            $order = new TransportOrder([...$input, 'shipment_id' => $shipment->id, 'number' => $this->nextNumber(), 'status' => TransportOrder::CONCEPT, 'created_by' => $actorId]);
            $order->save();

            return $order;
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
        if ($order->status === TransportOrder::CANCELLED) {
            throw ValidationException::withMessages(['status' => 'Een geannuleerde transportopdracht kan niet meer worden gewijzigd.']);
        }
        if (is_string($input['supplier_id'] ?? null)) {
            $this->checkSupplier($input['supplier_id']);
        }
        $order->fill($input);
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
        if ($order->status !== TransportOrder::CONCEPT || $order->mail_sent_at !== null) {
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
