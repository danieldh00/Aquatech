<?php

namespace App\Domains\Orderpick;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The orderpick app (ADR 0055): which orders can be picked, one order with its lines on warehouse order and the codes
 * that match a scan, and the pick itself. A pick is one shipment: the picked pieces leave the stock, what is less
 * stays on backorder (still reserved) for a next shipment; the last shipment marks the order shipped. The picker never
 * sees prices, the address or the name of the customer; only the packing slip and the label carry the address.
 */
final class Picking
{
    /** Most orders in the list at once (oldest first). */
    public const int LIST_LIMIT = 200;

    public function __construct(
        private readonly OrderSource $orders,
        private readonly ShipmentStock $stock,
        private readonly ArticleDirectory $articles,
        private readonly ShippingLabels $labels,
        private readonly AuditLog $audit,
    ) {}

    /**
     * The orders to pick, oldest first, without prices or customer details.
     *
     * @return array{data: list<array<string, mixed>>, truncated: bool}
     */
    public function list(): array
    {
        $orders = $this->orders->pickable(self::LIST_LIMIT + 1);
        $truncated = count($orders) > self::LIST_LIMIT;
        $orders = array_slice($orders, 0, self::LIST_LIMIT);
        $shipped = Shipments::shippedPerLine(self::lineIds($orders));
        $counts = Shipments::countPerOrder(array_map(static fn (PickOrder $order): string => $order->id, $orders));
        $stock = $this->stock->snapshot(self::articleIds($orders));

        $data = [];
        foreach ($orders as $order) {
            $lines = self::progress($order, $shipped, $stock);
            $open = array_filter($lines, static fn (array $line): bool => $line['remaining'] > 0);
            if ($open === []) {
                continue;
            }
            $ready = array_sum(array_column($open, 'ready'));
            $data[] = [
                'id' => $order->id,
                'number' => $order->number,
                'created_at' => $order->createdAt->toIso8601String(),
                'shipping_method' => $order->shippingMethod,
                'pickup' => $order->pickup(),
                'line_count' => count($open),
                'pieces' => array_sum(array_column($open, 'remaining')),
                'ready_pieces' => $ready,
                'waiting_for_stock' => $ready === 0,
                'had_shipments' => ($counts[$order->id] ?? 0) > 0,
            ];
        }

        return ['data' => $data, 'truncated' => $truncated];
    }

    /**
     * One order to pick: the open lines with what is ready, sorted on warehouse location (ready lines first), the codes
     * that match a scan, the shipments so far and whether a label can be made.
     *
     * @return array<string, mixed>
     *
     * @throws ShipmentRefused
     */
    public function detail(string $id): array
    {
        $order = $this->orders->find($id) ?? throw new ShipmentRefused(404, 'not_found');
        $shipments = Shipments::ofOrder($order->id);
        if (! $order->pickable && $shipments === []) {
            throw new ShipmentRefused(409, 'not_pickable');
        }
        $shipped = Shipments::shippedPerLine(array_map(static fn (PickOrderLine $line): string => $line->id, $order->lines));
        $articleIds = self::articleIds([$order]);
        $stock = $this->stock->snapshot($articleIds);
        $articles = $this->articles->byIds($articleIds);
        $packagingEans = [];
        foreach ($this->articles->packagings($articleIds) as $packaging) {
            $packagingEans[$packaging['article_id'].'@'.mb_strtoupper($packaging['code'])] = $packaging['ean'] ?? '';
        }

        $lines = [];
        foreach (self::progress($order, $shipped, $stock) as $index => $progress) {
            if ($progress['remaining'] <= 0) {
                continue;
            }
            $line = $order->lines[$index];
            $article = $line->articleId === null ? null : ($articles[$line->articleId] ?? null);
            $packaging = $line->packagingCode();
            $codes = $packaging === null
                ? [$article['ean'] ?? '', $article['code'] ?? $line->baseCode]
                : [$packagingEans[$line->articleId.'@'.mb_strtoupper($packaging)] ?? '', $line->code];
            $codes = array_values(array_unique(array_filter($codes, static fn (string $code): bool => $code !== '')));
            $lines[] = [
                'id' => $line->id,
                'code' => $line->code,
                'name' => $line->name,
                'unit' => $line->unit,
                'location' => $line->articleId === null ? '' : ($stock[$line->articleId]['location'] ?? ''),
                'ordered' => $line->qty,
                'shipped' => $progress['shipped'],
                'remaining' => $progress['remaining'],
                'ready' => $progress['ready'],
                'packaging' => $packaging === null ? null : ['code' => $packaging, 'factor' => $line->stockPer],
                'scan_codes' => $codes,
            ];
        }
        usort($lines, static function (array $left, array $right): int {
            $ready = (int) ($left['ready'] === 0) <=> (int) ($right['ready'] === 0);
            if ($ready !== 0) {
                return $ready;
            }
            if (($left['location'] === '') !== ($right['location'] === '')) {
                return $left['location'] === '' ? 1 : -1;
            }

            return strnatcasecmp($left['location'], $right['location']) ?: strcmp($left['name'], $right['name']);
        });

        return [
            'id' => $order->id,
            'number' => $order->number,
            'created_at' => $order->createdAt->toIso8601String(),
            'shipping_method' => $order->shippingMethod,
            'pickup' => $order->pickup(),
            'pickable' => $order->pickable,
            'shipment_count' => count($shipments),
            'lines' => $lines,
            'shipments' => $shipments,
            'label' => ['needed' => $this->labels->needed($order), 'available' => $this->labels->available($order)],
        ];
    }

    /**
     * Ships what was picked. `shipmentCount` is the number of shipments the picker knew: when someone else shipped in
     * the meantime nothing happens (409 `changed`).
     *
     * @param  list<array{line_id: string, qty: int}>  $picked
     * @return array{shipment: array<string, mixed>, complete: bool, number: string}
     *
     * @throws ShipmentRefused
     */
    public function pick(string $id, array $picked, int $shipmentCount, User $actor): array
    {
        $result = DB::transaction(function () use ($id, $picked, $shipmentCount, $actor): array {
            $order = $this->orders->lockForShipping($id) ?? throw new ShipmentRefused(404, 'not_found');
            if (! $order->pickable) {
                throw new ShipmentRefused(409, 'not_pickable');
            }
            $count = Shipments::countPerOrder([$order->id])[$order->id] ?? 0;
            if ($count !== $shipmentCount) {
                throw new ShipmentRefused(409, 'changed');
            }
            $byId = [];
            foreach ($order->lines as $line) {
                $byId[$line->id] = $line;
            }
            $shipped = Shipments::shippedPerLine(array_keys($byId));
            $wanted = [];
            foreach ($picked as $entry) {
                $line = $byId[$entry['line_id']] ?? throw new ShipmentRefused(422, 'unknown_line');
                if (isset($wanted[$line->id])) {
                    throw new ShipmentRefused(422, 'line_twice');
                }
                $remaining = $line->qty - ($shipped[$line->id] ?? 0);
                if ($entry['qty'] > $remaining) {
                    throw new ShipmentRefused(422, 'too_many', ['line_id' => $line->id], ['code' => $line->code, 'remaining' => $remaining]);
                }
                if ($entry['qty'] > 0) {
                    $wanted[$line->id] = $entry['qty'];
                }
            }
            if ($wanted === []) {
                throw new ShipmentRefused(422, 'nothing_picked');
            }

            $out = [];
            $left = [];
            $complete = true;
            foreach ($order->lines as $line) {
                $after = $line->qty - ($shipped[$line->id] ?? 0) - ($wanted[$line->id] ?? 0);
                $complete = $complete && $after <= 0;
                if ($line->articleId === null) {
                    continue;
                }
                $out[$line->articleId] = ($out[$line->articleId] ?? 0) + ($wanted[$line->id] ?? 0) * $line->stockPer;
                $left[$line->articleId] = ($left[$line->articleId] ?? 0) + max(0, $after) * $line->stockPer;
            }
            $shipment = Shipments::create($order, $count + 1, $wanted, $actor);
            $this->stock->issue($order->id, $order->number, array_filter($out, static fn (int $qty): bool => $qty > 0), $left, $actor);
            if ($complete) {
                if (! $this->orders->markShipped($order->id)) {
                    // The order left `nieuw` meanwhile: roll back shipment and stock booking.
                    throw new ShipmentRefused(409, 'changed');
                }
            }

            return ['shipment' => $shipment, 'shipment_number' => $count + 1, 'complete' => $complete, 'number' => $order->number, 'order_id' => $order->id, 'pieces' => array_sum($wanted)];
        });

        $this->audit->record('orderpick.picked', $actor->id, ['order' => $result['number'], 'shipment' => $result['shipment_number'], 'pieces' => $result['pieces'], 'complete' => $result['complete']]);
        if ($result['complete']) {
            OrderShipped::dispatch($result['order_id']);
        }

        return ['shipment' => $result['shipment'], 'complete' => $result['complete'], 'number' => $result['number']];
    }

    /**
     * Per line (same index as the order): shipped so far, still to ship, and how much of that is on hand now.
     *
     * @param  array<string, int>  $shipped
     * @param  array<string, array{on_hand: int, location: string}>  $stock
     * @return list<array{shipped: int, remaining: int, ready: int}>
     */
    private static function progress(PickOrder $order, array $shipped, array $stock): array
    {
        $free = array_map(static fn (array $row): int => $row['on_hand'], $stock);
        $progress = [];
        foreach ($order->lines as $line) {
            $done = $shipped[$line->id] ?? 0;
            $remaining = max(0, $line->qty - $done);
            $ready = 0;
            if ($line->articleId !== null && $remaining > 0) {
                $ready = min($remaining, intdiv($free[$line->articleId] ?? 0, $line->stockPer));
                $free[$line->articleId] = ($free[$line->articleId] ?? 0) - $ready * $line->stockPer;
            }
            $progress[] = ['shipped' => $done, 'remaining' => $remaining, 'ready' => $ready];
        }

        return $progress;
    }

    /**
     * @param  list<PickOrder>  $orders
     * @return list<string>
     */
    private static function lineIds(array $orders): array
    {
        $ids = [];
        foreach ($orders as $order) {
            foreach ($order->lines as $line) {
                $ids[] = $line->id;
            }
        }

        return $ids;
    }

    /**
     * @param  list<PickOrder>  $orders
     * @return list<string>
     */
    private static function articleIds(array $orders): array
    {
        $ids = [];
        foreach ($orders as $order) {
            foreach ($order->lines as $line) {
                if ($line->articleId !== null) {
                    $ids[$line->articleId] = true;
                }
            }
        }

        return array_keys($ids);
    }
}
