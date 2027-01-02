<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Orderpick\BackorderEntry;
use App\Domains\Orderpick\Shipment;
use App\Domains\Orderpick\Shipments;
use App\Domains\Webshop\DeliveryTerms;
use App\Domains\Webshop\IncomingDeliveries;

/**
 * What the customer sees of the delivery state of an order in the shop (TAK-0046): per line ordered, delivered and
 * still to deliver, a status, and for the open part the expected date. An order is "in backorder" once it had a
 * shipment or stayed behind at a pick and is still open. The warehouse list also shows an order that was short from the
 * start (docs/features/backorders.md); for the customer that order is simply open.
 * No prices, no internal reasons: only quantities, dates and track & trace of the customer's own order.
 */
final class OrderBackorders
{
    public const string DELIVERED = 'geleverd';

    public const string PARTLY_DELIVERED = 'deels_geleverd';

    public const string BACKORDER = 'backorder';

    /** Nothing shipped yet and no backorder: the order is simply waiting to be picked. */
    public const string OPEN = 'open';

    public function __construct(private readonly IncomingDeliveries $incoming, private readonly DeliveryTerms $terms) {}

    /**
     * The orders of the given ids (a new order only) that have an open backorder, as a set of order ids.
     *
     * @param  list<string>  $orderIds
     * @return array<string, true>
     */
    public function withOpenBackorder(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }
        $candidates = [];
        foreach ([Shipment::query(), BackorderEntry::query()] as $query) {
            foreach ($query->whereIn('web_order_id', $orderIds)->pluck('web_order_id') as $orderId) {
                if (is_string($orderId)) {
                    $candidates[$orderId] = true;
                }
            }
        }
        if ($candidates === []) {
            return [];
        }
        $orders = WebOrder::query()->select(['id'])->where('status', WebOrder::NEW)->whereIn('id', array_keys($candidates))
            ->with(['lines' => fn ($query) => $query->select(WebOrderLine::COLUMNS)])->get();
        $shipped = Shipments::shippedPerLine($this->lineIds($orders));
        $flagged = [];
        foreach ($orders as $order) {
            foreach ($order->lines as $line) {
                if ($line->qty - ($shipped[$line->id] ?? 0) > 0) {
                    $flagged[$order->id] = true;
                    break;
                }
            }
        }

        return $flagged;
    }

    /**
     * The delivery state of one order: its lines with the quantities, the shipments with track & trace and whether
     * anything is still in backorder.
     *
     * @return array{has_backorder: bool, lines: list<array<string, mixed>>, shipments: list<array<string, mixed>>}
     */
    public function forOrder(WebOrder $order): array
    {
        $lines = $order->lines->all();
        $shipped = Shipments::shippedPerLine(array_values(array_map(static fn (WebOrderLine $line): string => $line->id, $lines)));
        $started = $order->status === WebOrder::NEW && $this->started($order->id);
        $expected = $this->expected($lines, $shipped, $started);
        $rows = [];
        $open = false;
        foreach ($lines as $line) {
            $row = $this->lineRow($line, $shipped[$line->id] ?? 0, $started, $expected);
            $open = $open || ($started && $row['backorder'] > 0);
            $rows[] = $row;
        }

        return ['has_backorder' => $open, 'lines' => $rows, 'shipments' => $this->shipments($order->id)];
    }

    /**
     * All open backorder lines over the orders of a customer, oldest order first.
     *
     * @return list<array<string, mixed>>
     */
    public function openLinesOf(string $customerId): array
    {
        $ids = [];
        foreach (WebOrder::query()->where('customer_id', $customerId)->where('status', WebOrder::NEW)->pluck('id') as $id) {
            if (is_string($id)) {
                $ids[] = $id;
            }
        }
        $flagged = array_keys($this->withOpenBackorder($ids));
        if ($flagged === []) {
            return [];
        }
        $orders = WebOrder::query()->select(['id', 'number', 'created_at'])->whereIn('id', $flagged)
            ->with(['lines' => fn ($query) => $query->select(WebOrderLine::COLUMNS)->orderBy('position')])
            ->orderBy('created_at')->orderBy('number')->get();
        $allLines = [];
        foreach ($orders as $order) {
            array_push($allLines, ...$order->lines->all());
        }
        $shipped = Shipments::shippedPerLine(array_map(static fn (WebOrderLine $line): string => $line->id, $allLines));
        $expected = $this->expected($allLines, $shipped, true);
        $data = [];
        foreach ($orders as $order) {
            foreach ($order->lines as $line) {
                $row = $this->lineRow($line, $shipped[$line->id] ?? 0, true, $expected);
                if ($row['backorder'] > 0) {
                    $data[] = ['order_id' => $order->id, 'order_number' => $order->number, 'ordered_at' => $order->created_at?->toIso8601String(), ...$row];
                }
            }
        }

        return $data;
    }

    /**
     * @param  array{dates: array<string, string>, leads: array<string, string>}  $expected
     * @return array<string, mixed>
     */
    private function lineRow(WebOrderLine $line, int $shipped, bool $started, array $expected): array
    {
        $shipped = min($line->qty, $shipped);
        $remaining = max(0, $line->qty - $shipped);
        $status = match (true) {
            $remaining === 0 => self::DELIVERED,
            $shipped > 0 => self::PARTLY_DELIVERED,
            $started => self::BACKORDER,
            default => self::OPEN,
        };

        return [
            'position' => $line->position,
            'code' => $line->code,
            'name' => $line->name,
            'unit' => $line->unit,
            'ordered' => $line->qty,
            'delivered' => $shipped,
            // Only a started order has a backorder; before that the open pieces are just not picked yet.
            'backorder' => $started ? $remaining : 0,
            'status' => $status,
            // Without a purchase order with a date the own lead time of the article; both null = "Levertijd volgt".
            'expected_on' => $started && $remaining > 0 && $line->article_id !== null ? ($expected['dates'][$line->article_id] ?? null) : null,
            'lead_text' => $started && $remaining > 0 && $line->article_id !== null ? ($expected['leads'][$line->article_id] ?? null) : null,
        ];
    }

    /**
     * The expected dates of the open lines and, for articles without one, the own lead time as a sentence.
     *
     * @param  iterable<WebOrderLine>  $lines
     * @param  array<string, int>  $shipped
     * @return array{dates: array<string, string>, leads: array<string, string>}
     */
    private function expected(iterable $lines, array $shipped, bool $started): array
    {
        if (! $started) {
            return ['dates' => [], 'leads' => []];
        }
        $articles = [];
        foreach ($lines as $line) {
            if ($line->article_id !== null && $line->qty - ($shipped[$line->id] ?? 0) > 0) {
                $articles[$line->article_id] = true;
            }
        }

        $dates = $this->incoming->expectedOn(array_keys($articles), true);

        return ['dates' => $dates, 'leads' => $this->terms->leadSentences(array_keys(array_diff_key($articles, $dates)))];
    }

    private function started(string $orderId): bool
    {
        return Shipment::query()->where('web_order_id', $orderId)->exists() || BackorderEntry::query()->where('web_order_id', $orderId)->exists();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function shipments(string $orderId): array
    {
        $rows = Shipment::query()->select(['id', 'number', 'carrier', 'tracking_code', 'created_at'])->where('web_order_id', $orderId)
            ->orderBy('number')->get();

        return array_values($rows->map(static fn (Shipment $shipment): array => [
            'number' => $shipment->number,
            'carrier' => $shipment->carrier,
            'tracking_code' => $shipment->tracking_code,
            'shipped_at' => $shipment->created_at?->toIso8601String(),
        ])->all());
    }

    /**
     * @param  iterable<WebOrder>  $orders
     * @return list<string>
     */
    private function lineIds(iterable $orders): array
    {
        $ids = [];
        foreach ($orders as $order) {
            foreach ($order->lines as $line) {
                $ids[] = $line->id;
            }
        }

        return $ids;
    }
}
