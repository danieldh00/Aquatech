<?php

namespace App\Domains\Purchasing\Shipments;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates, changes and deletes shipments and links them to purchase orders (Melding: TAK-0033).
 */
final class Shipments
{
    /**
     * @param  array<string, mixed>  $input  validated shipment fields
     * @param  list<string>  $orderIds
     */
    public function create(array $input, array $orderIds, ?string $actorId): Shipment
    {
        return DB::transaction(function () use ($input, $orderIds, $actorId): Shipment {
            $shipment = new Shipment([...$input, 'number' => $this->nextNumber(), 'created_by' => $actorId]);
            $shipment->save();
            $this->syncOrders($shipment, $orderIds);

            return $shipment;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(Shipment $shipment, array $input): Shipment
    {
        $shipment->fill($input)->save();

        return $shipment;
    }

    /**
     * Changes the fields and, when given, replaces the orders, all or nothing: a refused order list leaves the fields as they were.
     *
     * @param  array<string, mixed>  $input
     * @param  list<string>|null  $orderIds
     */
    public function updateWithOrders(Shipment $shipment, array $input, ?array $orderIds): Shipment
    {
        return DB::transaction(function () use ($shipment, $input, $orderIds): Shipment {
            $this->update($shipment, $input);
            if ($orderIds !== null) {
                $this->syncOrders($shipment, $orderIds);
            }

            return $shipment;
        });
    }

    /** A shipment that already arrived or was received is kept for the history; only planned or cancelled ones go. */
    public function delete(Shipment $shipment): void
    {
        if (! in_array($shipment->status, [Shipment::PLANNED, Shipment::CANCELLED], true)) {
            throw ValidationException::withMessages(['status' => 'Een zending die onderweg is of is aangekomen kan niet worden verwijderd; annuleer hem.']);
        }
        // Deleting the shipment takes its transport orders along; a carrier that already has one still comes.
        $running = TransportOrder::query()->where('shipment_id', $shipment->id)->where('status', '!=', TransportOrder::CANCELLED)
            ->where(static fn (Builder $query) => $query->whereIn('status', [TransportOrder::SENT, TransportOrder::INVOICED])->orWhereNotNull('mail_sent_at')->orWhere('carrier_reference', '!=', ''))
            ->orderBy('number')->first(['id', 'number']);
        if ($running !== null) {
            throw ValidationException::withMessages(['status' => "Transportopdracht {$running->number} is al verstuurd of aangemeld bij de vervoerder. Annuleer die eerst."]);
        }
        $shipment->delete();
    }

    /**
     * Replaces the orders of a shipment. A cancelled order cannot be linked.
     *
     * @param  list<string>  $orderIds
     */
    public function syncOrders(Shipment $shipment, array $orderIds): void
    {
        $orderIds = array_values(array_unique($orderIds));
        $found = PurchaseOrder::query()->whereIn('id', $orderIds)->pluck('status', 'id');
        foreach ($orderIds as $orderId) {
            if (! isset($found[$orderId])) {
                throw ValidationException::withMessages(['order_ids' => 'Een inkooporder bestaat niet.']);
            }
            if ($found[$orderId] === PurchaseOrder::CANCELLED) {
                throw ValidationException::withMessages(['order_ids' => 'Een geannuleerde inkooporder kan niet aan een zending hangen.']);
            }
        }
        DB::transaction(function () use ($shipment, $orderIds): void {
            ShipmentOrder::query()->where('shipment_id', $shipment->id)->whereNotIn('order_id', $orderIds)->delete();
            /** @var list<string> $existing */
            $existing = ShipmentOrder::query()->where('shipment_id', $shipment->id)->pluck('order_id')->all();
            foreach (array_diff($orderIds, $existing) as $orderId) {
                ShipmentOrder::query()->create(['shipment_id' => $shipment->id, 'order_id' => $orderId]);
            }
        });
    }

    /** The next number ZD<year>-0001; an advisory lock keeps two shipments at the same moment apart. */
    public function nextNumber(): string
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['shipment-number']);
        $prefix = 'ZD'.now('Europe/Amsterdam')->format('Y').'-';
        $last = Shipment::query()->where('number', 'like', $prefix.'%')->orderByDesc('number')->value('number');
        $sequence = is_string($last) ? (int) substr($last, strlen($prefix)) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
