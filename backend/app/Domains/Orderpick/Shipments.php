<?php

namespace App\Domains\Orderpick;

use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Reading and writing shipments (ADR 0055): what each order line has shipped so far, the shipments of an order and a
 * new shipment with its lines.
 */
final class Shipments
{
    /**
     * Pieces shipped per order line.
     *
     * @param  list<string>  $lineIds
     * @return array<string, int>
     */
    public static function shippedPerLine(array $lineIds): array
    {
        $shipped = [];
        foreach (array_chunk(array_values(array_unique($lineIds)), 1000) as $chunk) {
            $rows = ShipmentLine::query()->whereIn('web_order_line_id', $chunk)->groupBy('web_order_line_id')
                ->select('web_order_line_id')->selectRaw('sum(qty) as qty')->toBase()->get();
            foreach ($rows as $row) {
                /** @var object{web_order_line_id: string, qty: int|string} $row */
                $shipped[$row->web_order_line_id] = (int) $row->qty;
            }
        }

        return $shipped;
    }

    /**
     * Number of shipments per order.
     *
     * @param  list<string>  $orderIds
     * @return array<string, int>
     */
    public static function countPerOrder(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }
        $counts = [];
        $rows = Shipment::query()->whereIn('web_order_id', $orderIds)->groupBy('web_order_id')
            ->select('web_order_id')->selectRaw('count(*) as shipments')->toBase()->get();
        foreach ($rows as $row) {
            /** @var object{web_order_id: string, shipments: int|string} $row */
            $counts[$row->web_order_id] = (int) $row->shipments;
        }

        return $counts;
    }

    /**
     * When the last shipment of an order left; null when nothing was shipped (start of the return period, ADR 0057).
     */
    public static function lastShippedAt(string $orderId): ?CarbonImmutable
    {
        $last = Shipment::query()->where('web_order_id', $orderId)->orderByDesc('created_at')->first(['created_at']);

        return $last?->created_at;
    }

    /**
     * Whether the picking round that started then has been shipped: what is left of the order is a new round. The start stays on
     * the order after a partial shipment, because a stock count sent afterwards still needs it (PickedGoods).
     */
    public static function roundShipped(string $orderId, ?CarbonImmutable $startedAt): bool
    {
        return $startedAt !== null && self::lastShippedAt($orderId)?->greaterThanOrEqualTo($startedAt) === true;
    }

    /**
     * The shipments of each order, oldest first, with the pieces per order line.
     *
     * @param  list<string>  $orderIds
     * @return array<string, list<array{id: string, number: int, tracking_code: string, at: CarbonImmutable, lines: array<string, int>}>>
     */
    public static function perOrder(array $orderIds): array
    {
        $perOrder = [];
        $shipments = $orderIds === [] ? [] : Shipment::query()->select(['id', 'web_order_id', 'number', 'tracking_code', 'created_at'])->whereIn('web_order_id', $orderIds)->whereNotNull('created_at')
            ->with(['lines' => fn ($query) => $query->select(['id', 'shipment_id', 'web_order_line_id', 'qty'])])->orderBy('created_at')->orderBy('number')->get();
        foreach ($shipments as $shipment) {
            if ($shipment->created_at !== null) {
                $lines = [];
                foreach ($shipment->lines as $line) {
                    $lines[$line->web_order_line_id] = ($lines[$line->web_order_line_id] ?? 0) + $line->qty;
                }
                $perOrder[$shipment->web_order_id][] = ['id' => $shipment->id, 'number' => $shipment->number, 'tracking_code' => $shipment->tracking_code ?? '', 'at' => $shipment->created_at, 'lines' => $lines];
            }
        }

        return $perOrder;
    }

    /**
     * Shipments whose shipping mail is due (ADR 0059): not mailed, shipped in the last days, and with their track &
     * trace code, or without one after a while (no DPD label made, or a carrier without codes).
     *
     * @return list<array{id: string, web_order_id: string, number: int, carrier: string, tracking_code: ?string, lines: array<string, int>}>
     */
    public static function awaitingMail(int $limit): array
    {
        $shipments = Shipment::query()->select(['id', 'web_order_id', 'number', 'carrier', 'tracking_code'])
            ->whereNull('mail_sent_at')
            ->where('created_at', '>', now()->subDays(3))
            ->where(fn ($query) => $query->where('carrier', '!=', 'dpd')->orWhereNotNull('tracking_code')->orWhere('created_at', '<', now()->subHours(2)))
            ->with(['lines' => fn ($query) => $query->select(['id', 'shipment_id', 'web_order_line_id', 'qty'])])
            ->orderBy('created_at')->limit($limit)->get();
        $due = [];
        foreach ($shipments as $shipment) {
            $lines = [];
            foreach ($shipment->lines as $line) {
                $lines[$line->web_order_line_id] = $line->qty;
            }
            $due[] = ['id' => $shipment->id, 'web_order_id' => $shipment->web_order_id, 'number' => $shipment->number, 'carrier' => $shipment->carrier, 'tracking_code' => $shipment->tracking_code, 'lines' => $lines];
        }

        return $due;
    }

    /**
     * Claims the shipping mail of a shipment; false when another round claimed it first.
     */
    public static function claimMail(string $shipmentId): bool
    {
        return DB::table('web_order_shipments')->where('id', $shipmentId)->where('tenant_id', app(Tenancy::class)->id())
            ->whereNull('mail_sent_at')->update(['mail_sent_at' => now()]) === 1;
    }

    /** Gives a claimed mail back when queueing it failed, so the next round tries again. */
    public static function releaseMail(string $shipmentId): void
    {
        DB::table('web_order_shipments')->where('id', $shipmentId)->where('tenant_id', app(Tenancy::class)->id())
            ->update(['mail_sent_at' => null]);
    }

    /**
     * The shipments of an order, oldest first, with their lines (order line id and pieces), never the label itself.
     *
     * @return list<array<string, mixed>>
     */
    public static function ofOrder(string $orderId): array
    {
        $shipments = Shipment::query()->select(Shipment::COLUMNS)->where('web_order_id', $orderId)->orderBy('number')
            ->with(['lines' => fn ($query) => $query->select(['id', 'shipment_id', 'web_order_line_id', 'qty'])])->get();

        return array_values(array_map(self::data(...), $shipments->all()));
    }

    /**
     * Writes a new shipment with the picked pieces per order line.
     *
     * @param  array<string, int>  $pieces  order line id => pieces
     * @return array<string, mixed>
     */
    public static function create(PickOrder $order, int $number, array $pieces, User $actor, ?string $clientId = null, ?string $trackingCode = null): array
    {
        $shipment = Shipment::query()->create([
            'web_order_id' => $order->id,
            'number' => $number,
            'shipped_by' => $actor->id,
            'shipped_by_name' => mb_substr($actor->name, 0, 120),
            'carrier' => $order->shippingMethod,
            'client_id' => $clientId,
            'tracking_code' => $trackingCode,
        ]);
        foreach ($pieces as $lineId => $qty) {
            ShipmentLine::query()->create(['shipment_id' => $shipment->id, 'web_order_line_id' => $lineId, 'qty' => $qty]);
        }
        $shipment->load(['lines' => fn ($query) => $query->select(['id', 'shipment_id', 'web_order_line_id', 'qty'])]);

        return self::data($shipment);
    }

    /**
     * The shipment a pick key made earlier on this order, or null.
     *
     * @return array<string, mixed>|null
     */
    public static function byClientId(string $orderId, string $clientId): ?array
    {
        $shipment = Shipment::query()->select(Shipment::COLUMNS)->where('web_order_id', $orderId)->where('client_id', $clientId)
            ->with(['lines' => fn ($query) => $query->select(['id', 'shipment_id', 'web_order_line_id', 'qty'])])->first();

        return $shipment === null ? null : self::data($shipment);
    }

    /** Gives a shipment that left without a tracking code the one of a label made afterwards. */
    public static function fillTracking(string $shipmentId, string $code): void
    {
        Shipment::query()->whereKey($shipmentId)->whereNull('tracking_code')->update(['tracking_code' => $code]);
    }

    /** True when every line of the order is fully shipped. */
    public static function isComplete(PickOrder $order): bool
    {
        $shipped = self::shippedPerLine(array_map(static fn ($line): string => $line->id, $order->lines));
        foreach ($order->lines as $line) {
            if ($line->qty - ($shipped[$line->id] ?? 0) > 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public static function data(Shipment $shipment): array
    {
        return [
            'id' => $shipment->id,
            'number' => $shipment->number,
            'shipped_at' => $shipment->created_at?->toIso8601String(),
            'shipped_by_name' => $shipment->shipped_by_name,
            'carrier' => $shipment->carrier,
            'tracking_code' => $shipment->tracking_code,
            'has_label' => $shipment->label_at !== null,
            'lines' => array_values(array_map(static fn (ShipmentLine $line): array => ['line_id' => $line->web_order_line_id, 'qty' => $line->qty], $shipment->lines->all())),
        ];
    }
}
