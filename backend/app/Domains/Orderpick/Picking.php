<?php

namespace App\Domains\Orderpick;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Audit\AuditLog;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockBudget;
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
        private readonly GoLabels $go,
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
        $pickers = self::pickerNames($orders);
        $shipments = Shipments::perOrder(array_map(static fn (PickOrder $order): string => $order->id, $orders));

        $data = [];
        foreach ($orders as $order) {
            $lines = self::progress($order, $shipped, $stock);
            $open = array_filter($lines, static fn (array $line): bool => $line['remaining'] > 0);
            if ($open === []) {
                continue;
            }
            $ready = 0;
            $stockOrder = self::hasStockLine($order, $shipped);
            foreach ($open as $index => $progress) {
                // Lines without a stock article are always deliverable; they only make an order "ready" when it has no stock line at all.
                $ready += $order->lines[$index]->articleId === null && $stockOrder ? 0 : $progress['ready'];
            }
            $lastShipment = array_last($shipments[$order->id] ?? []);
            $picking = self::statusName($order, $order->pickingStartedAt !== null && $lastShipment !== null && $lastShipment['at']->greaterThanOrEqualTo($order->pickingStartedAt));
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
                'slip_printed_at' => $order->slipPrintedAt?->toIso8601String(),
                'picking' => $picking,
                'picking_by' => $picking === 'in_picking' ? ($pickers[$order->pickingStartedBy ?? ''] ?? null) : null,
                'dropshipping' => $order->dropshipping,
            ];
        }

        return ['data' => $data, 'truncated' => $truncated];
    }

    /**
     * The orders and open lines for the pre-pick packing slips. Refuses (409 `slips_refused`, with the order numbers
     * in the message) an order that cannot be picked, that waits for stock or whose own customer slip goes in the
     * parcel (dropshipping: print that one from the pick screen).
     *
     * @param  list<string>  $ids
     * @return list<array{order: PickOrder, lines: list<array<mixed>>}>
     *
     * @throws ShipmentRefused
     */
    public function slipEntries(array $ids): array
    {
        $entries = [];
        $refused = [];
        foreach ($ids as $id) {
            $order = $this->orders->find($id);
            if ($order === null || ! $order->pickable || $order->dropshipping) {
                $refused[] = $order->number ?? $id;

                continue;
            }
            $detail = $this->detail($id);
            $lines = [];
            foreach (is_array($detail['lines']) ? $detail['lines'] : [] as $line) {
                if (is_array($line) && is_int($line['ready'] ?? null) && $line['ready'] > 0) {
                    $lines[] = $line;
                }
            }
            if ($lines === []) {
                $refused[] = $order->number;

                continue;
            }
            $entries[] = ['order' => $order, 'lines' => $lines];
        }
        if ($refused !== []) {
            throw new ShipmentRefused(409, 'slips_refused', ['orders' => $refused], ['numbers' => implode(', ', $refused)]);
        }

        return $entries;
    }

    /**
     * Remembers that the slips of these orders were printed.
     *
     * @param  list<string>  $ids
     */
    public function slipsPrinted(array $ids): void
    {
        $this->orders->markSlipsPrinted($ids);
    }

    /**
     * The backorders (TAK-0023): open lines of orders that had a partial shipment or stayed behind at a pick, and
     * lines of other orders that neither their reservation nor the free stock covers (Melding: TAK-0529), with the
     * pieces still to ship, what is ready now and the last reason. No prices, no customer data.
     *
     * @return array{data: list<array<string, mixed>>, truncated: bool}
     */
    public function backorders(): array
    {
        $short = $this->stock->short($this->orders->untouched());
        $orders = $this->orders->withBackorders(self::LIST_LIMIT + 1, array_keys($short));
        $truncated = count($orders) > self::LIST_LIMIT;
        $orders = array_slice($orders, 0, self::LIST_LIMIT);
        $shipped = Shipments::shippedPerLine(self::lineIds($orders));
        $logged = [];
        foreach (BackorderEntry::query()->whereIn('web_order_id', array_map(static fn (PickOrder $order): string => $order->id, $orders))->orderBy('created_at')->get() as $entry) {
            $logged[$entry->web_order_id][$entry->web_order_line_id] = ['reason' => $entry->reason, 'since' => $entry->created_at?->toIso8601String()];
        }
        $stock = $this->stock->snapshot(self::articleIds($orders));

        $data = [];
        foreach ($orders as $order) {
            foreach (self::progress($order, $shipped, $stock) as $index => $progress) {
                if ($progress['remaining'] <= 0) {
                    continue;
                }
                $line = $order->lines[$index];
                if (isset($short[$order->id]) && ! in_array($line->articleId, $short[$order->id], true)) {
                    // Nobody picked this order yet: only the lines it cannot deliver are on backorder (Melding: TAK-0529).
                    continue;
                }
                $data[] = [
                    'order_id' => $order->id, 'order_number' => $order->number, 'ordered_at' => $order->createdAt->toIso8601String(),
                    'code' => $line->code, 'name' => $line->name, 'unit' => $line->unit,
                    'ordered' => $line->qty, 'shipped' => $progress['shipped'], 'remaining' => $progress['remaining'], 'ready' => $progress['ready'],
                    'reason' => $logged[$order->id][$line->id]['reason'] ?? null, 'since' => $logged[$order->id][$line->id]['since'] ?? null,
                ];
            }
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
        $partIds = [];
        foreach ($stock as $row) {
            $partIds = [...$partIds, ...array_column($row['parts'] ?? [], 'article_id')];
        }
        $articles = $this->articles->byIds(array_values(array_unique([...$articleIds, ...$partIds])));
        $packagingEans = [];
        $packagingLocations = [];
        foreach ($this->articles->packagings($articleIds) as $packaging) {
            $key = $packaging['article_id'].'@'.mb_strtoupper($packaging['code']);
            $packagingEans[$key] = $packaging['ean'] ?? '';
            $packagingLocations[$key] = $packaging['location'];
        }
        $categories = $this->articles->mainCategoryNames($articleIds);

        $hasStockLine = self::hasStockLine($order, $shipped);
        $lines = [];
        $sortKeys = [];
        foreach (self::progress($order, $shipped, $stock) as $index => $progress) {
            if ($progress['remaining'] <= 0) {
                continue;
            }
            $line = $order->lines[$index];
            if ($line->articleId === null && $hasStockLine) {
                // Labour, discount or a free code: nothing to scan or pick, it ships with the last stock line (TAK-0097).
                continue;
            }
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
                // A packaging without a location of its own is picked where the article is (TAK-0049).
                'location' => $line->articleId === null ? '' : (($packaging === null ? '' : ($packagingLocations[$line->articleId.'@'.mb_strtoupper($packaging)] ?? '')) ?: ($stock[$line->articleId]['location'] ?? '')),
                'ordered' => $line->qty,
                'shipped' => $progress['shipped'],
                'remaining' => $progress['remaining'],
                'ready' => $progress['ready'],
                'packaging' => $packaging === null ? null : ['code' => $packaging, 'factor' => $line->stockPer],
                'scan_codes' => $codes,
                // Pieces of a composed product that are not assembled yet: what to fetch for them (Melding: TAK-0373).
                'to_make' => $progress['to_make'],
                'parts' => $progress['to_make'] === 0 ? [] : self::partsToFetch($line->articleId === null ? [] : ($stock[$line->articleId]['parts'] ?? []), $progress['to_make'], $articles),
            ];
            $sortKeys[$line->id] = ['category' => $article === null ? '' : ($categories[$article['id']] ?? ''), 'code' => $line->baseCode];
        }
        $this->sortLines($lines, $sortKeys);

        return [
            'id' => $order->id,
            'number' => $order->number,
            'created_at' => $order->createdAt->toIso8601String(),
            'shipping_method' => $order->shippingMethod,
            'pickup' => $order->pickup(),
            'pickable' => $order->pickable,
            // An added article that is not paid yet: picking is refused until it is (Melding: TAK-0530).
            'supplement_unpaid' => $order->pickable && $this->orders->hasOpenSupplement($order->id),
            'allow_partial' => $order->allowPartial,
            'shipment_count' => count($shipments),
            'picking' => self::statusOf($order),
            'lines' => $lines,
            'shipments' => $shipments,
            'backorder_log' => $this->backorderLog($order),
            'label' => ['needed' => $this->labels->needed($order), 'available' => $this->labels->available($order)],
            // The GO! label step (TAK-0042) is for orders without a DPD label; DPD keeps its own flow.
            'go' => $this->goOf($order),
        ];
    }

    /**
     * Sorts the lines of an order for picking (TAK-0049): ready lines first, then lines with a location in walking-route
     * order (a code outside the route after the listed ones, naturally sorted), and lines without a location at the
     * bottom by main category and article code.
     *
     * @param  list<array<string, mixed>>  $lines  with `id`, `ready`, `location` and `name`
     * @param  array<string, array{category: string, code: string}>  $keys  line id => category and article code
     */
    private function sortLines(array &$lines, array $keys): void
    {
        $route = $this->stock->routeOrder();
        $text = static fn (mixed $value): string => is_string($value) ? $value : '';
        usort($lines, static function (array $left, array $right) use ($route, $keys, $text): int {
            $ready = (int) ($left['ready'] === 0) <=> (int) ($right['ready'] === 0);
            if ($ready !== 0) {
                return $ready;
            }
            $leftLocation = $text($left['location']);
            $rightLocation = $text($right['location']);
            if (($leftLocation === '') !== ($rightLocation === '')) {
                return $leftLocation === '' ? 1 : -1;
            }
            if ($leftLocation === '') {
                $leftKey = $keys[$text($left['id'])] ?? ['category' => '', 'code' => ''];
                $rightKey = $keys[$text($right['id'])] ?? ['category' => '', 'code' => ''];
                // Without a main category last, so the bottom of the list is ordered and the unknown stays at the very end.
                if (($leftKey['category'] === '') !== ($rightKey['category'] === '')) {
                    return $leftKey['category'] === '' ? 1 : -1;
                }

                return strnatcasecmp($leftKey['category'], $rightKey['category']) ?: strnatcasecmp($leftKey['code'], $rightKey['code']);
            }
            $leftPlace = $route[mb_strtolower($leftLocation)] ?? PHP_INT_MAX;
            $rightPlace = $route[mb_strtolower($rightLocation)] ?? PHP_INT_MAX;

            return $leftPlace <=> $rightPlace ?: strnatcasecmp($leftLocation, $rightLocation) ?: strcmp($text($left['name']), $text($right['name']));
        });
    }

    /**
     * Starts picking (TAK-0042): the order gets the status "In picking" with who and when, and is locked for edits by
     * the customer and for changes of lines by staff. A prepaid order waits until it is paid, additional invoice
     * included. Starting again by the same user is a no-op; another user gets 409 `picking_taken`. After a partial shipment
     * the rest is a new round that can be started again.
     *
     * @return array<string, mixed>
     *
     * @throws ShipmentRefused
     */
    public function start(string $id, User $actor): array
    {
        $order = DB::transaction(function () use ($id, $actor): PickOrder {
            $order = $this->orders->lockForShipping($id) ?? throw new ShipmentRefused(404, 'not_found');
            if (! $order->pickable) {
                throw new ShipmentRefused(409, 'not_pickable');
            }
            if ($this->orders->hasOpenSupplement($order->id)) {
                throw new ShipmentRefused(409, 'supplement_unpaid');
            }
            $running = ! self::roundShipped($order);
            if ($running && $order->pickedAt !== null) {
                throw new ShipmentRefused(409, 'already_picked');
            }
            if ($running && $order->pickingStartedAt !== null) {
                if ($order->pickingStartedBy !== $actor->id) {
                    throw new ShipmentRefused(409, 'picking_taken');
                }

                return $order;
            }
            $this->go->settle($order);
            $this->orders->setPicking($order->id, now()->toImmutable(), $actor->id, null);
            $this->audit->record('orderpick.picking_started', $actor->id, ['order' => $order->number]);

            return $order;
        });

        return $this->status($order->id);
    }

    /**
     * Cancels picking (also after "Gepickt"): the order is open for edits again. Not possible once this round was shipped. Only the picker who started it, or someone with the right Voorraad (409 `picking_not_yours`).
     *
     * @return array<string, mixed>
     *
     * @throws ShipmentRefused
     */
    public function cancel(string $id, User $actor): array
    {
        DB::transaction(function () use ($id, $actor): void {
            $order = $this->orders->lockForShipping($id) ?? throw new ShipmentRefused(404, 'not_found');
            if ($order->pickingStartedAt === null) {
                return;
            }
            self::requireOwner($order, $actor);
            if (self::roundShipped($order)) {
                throw new ShipmentRefused(409, 'picking_cancel_refused');
            }
            $this->orders->setPicking($order->id, null, null, null);
            $this->audit->record('orderpick.picking_cancelled', $actor->id, ['order' => $order->number]);
        });

        return $this->status($id);
    }

    /**
     * Finishes picking: status "Gepickt". Only after picking was started, by the same picker or someone with the right Voorraad; repeating it changes nothing.
     *
     * @return array<string, mixed>
     *
     * @throws ShipmentRefused
     */
    public function finish(string $id, User $actor): array
    {
        DB::transaction(function () use ($id, $actor): void {
            $order = $this->orders->lockForShipping($id) ?? throw new ShipmentRefused(404, 'not_found');
            if ($order->pickingStartedAt === null || ($order->pickable && self::roundShipped($order))) {
                throw new ShipmentRefused(409, 'picking_not_started');
            }
            self::requireOwner($order, $actor);
            if ($order->pickedAt !== null) {
                return;
            }
            $this->orders->setPicking($order->id, $order->pickingStartedAt, $order->pickingStartedBy, now()->toImmutable());
            $this->audit->record('orderpick.picking_finished', $actor->id, ['order' => $order->number]);
        });

        return $this->status($id);
    }

    /**
     * The picking status of an order: `none`, `in_picking` or `picked`, with when and by whom (user id).
     *
     * @return array<string, mixed>
     *
     * @throws ShipmentRefused
     */
    public function status(string $id): array
    {
        $order = $this->orders->find($id) ?? throw new ShipmentRefused(404, 'not_found');

        return self::statusOf($order);
    }

    /**
     * The GO! part of the detail: unavailable for a DPD label or a pickup, otherwise the state once the link is ready.
     *
     * @return array<string, mixed>
     */
    private function goOf(PickOrder $order): array
    {
        if ($this->labels->available($order) || $order->pickup()) {
            return ['available' => false];
        }
        $available = $this->go->available($order);

        return ['available' => $available, ...($available ? $this->go->state($order) : [])];
    }

    /**
     * Only the picker who started an order, or someone with the full level of Voorraad, may cancel or finish its picking.
     *
     * @throws ShipmentRefused
     */
    private static function requireOwner(PickOrder $order, User $actor): void
    {
        if ($order->pickingStartedBy !== null && $order->pickingStartedBy !== $actor->id && ! $actor->hasRight('voorraad.volledig')) {
            throw new ShipmentRefused(409, 'picking_not_yours');
        }
    }

    /**
     * Whether the picking that was started has been shipped: what is left is a new round.
     */
    private static function roundShipped(PickOrder $order): bool
    {
        return Shipments::roundShipped($order->id, $order->pickingStartedAt);
    }

    /** The rest of an order whose round was shipped is not being picked yet. */
    private static function statusName(PickOrder $order, bool $roundShipped): string
    {
        return match (true) {
            $order->pickable && $roundShipped => 'none',
            $order->pickedAt !== null => 'picked',
            default => $order->pickingStartedAt !== null ? 'in_picking' : 'none',
        };
    }

    /**
     * The names of who started picking these orders.
     *
     * @param  list<PickOrder>  $orders
     * @return array<string, string> user id => name
     */
    private static function pickerNames(array $orders): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn (PickOrder $order): ?string => $order->pickingStartedBy, $orders))));
        $names = [];
        foreach ($ids === [] ? [] : User::query()->whereIn('id', $ids)->get(['id', 'name']) as $user) {
            $names[$user->id] = $user->name;
        }

        return $names;
    }

    /**
     * @return array{status: string, started_at: string|null, started_by: string|null, started_by_name: string|null, picked_at: string|null}
     */
    private static function statusOf(PickOrder $order): array
    {
        $status = self::statusName($order, self::roundShipped($order));
        if ($status === 'none') {
            return ['status' => $status, 'started_at' => null, 'started_by' => null, 'started_by_name' => null, 'picked_at' => null];
        }

        return [
            'status' => $status,
            'started_at' => $order->pickingStartedAt?->toIso8601String(),
            'started_by' => $order->pickingStartedBy,
            'started_by_name' => self::pickerNames([$order])[$order->pickingStartedBy ?? ''] ?? null,
            'picked_at' => $order->pickedAt?->toIso8601String(),
        ];
    }

    /**
     * Ships what was picked. `shipmentCount` is the number of shipments the picker knew: when someone else shipped in
     * the meantime nothing happens (409 `changed`). An unpaid additional invoice stops it like the start (409
     * `supplement_unpaid`), and so does a colleague who is picking the order (409 `picking_taken`) unless `$takeOver` or the
     * full level of Voorraad. Shipping ends the picking: a complete order is picked, a rest starts a new round.
     *
     * @param  list<array{line_id: string, qty: int}>  $picked
     * @param  array<string, array{reason: string, actual_stock: int|null}>  $reasons  why a line stays on backorder (default: too little stock)
     * @param  string|null  $clientId  key from the device: the same key again returns the first shipment and books nothing
     * @param  string|null  $trackingCode  tracking code typed with the shipment (TAK-0056); it goes into the shipping mail for any carrier
     * @return array{shipment: array<string, mixed>, complete: bool, number: string}
     *
     * @throws ShipmentRefused
     */
    public function pick(string $id, array $picked, int $shipmentCount, User $actor, array $reasons = [], ?string $clientId = null, ?string $trackingCode = null, bool $takeOver = false): array
    {
        $result = DB::transaction(function () use ($id, $picked, $shipmentCount, $actor, $reasons, $clientId, $trackingCode, $takeOver): array {
            $order = $this->orders->lockForShipping($id) ?? throw new ShipmentRefused(404, 'not_found');
            if ($clientId !== null && ($earlier = Shipments::byClientId($order->id, $clientId)) !== null) {
                // The same pick again (lost answer): hand back the first shipment, book nothing. A key reused for other
                // pieces is not the same pick: refuse it so the picker never sees quantities that were not shipped.
                /** @var list<array{line_id: string, qty: int}> $earlierLines */
                $earlierLines = $earlier['lines'];
                // Lines without a stock article were added by the server (TAK-0097); the device never sends them.
                $nonStock = [];
                foreach ($order->lines as $orderLine) {
                    if ($orderLine->articleId === null && self::hasStockLine($order)) {
                        $nonStock[$orderLine->id] = true;
                    }
                }
                $first = [];
                foreach ($earlierLines as $line) {
                    if (! isset($nonStock[$line['line_id']])) {
                        $first[$line['line_id']] = $line['qty'];
                    }
                }
                $again = [];
                foreach ($picked as $entry) {
                    if ($entry['qty'] > 0 && ! isset($nonStock[$entry['line_id']])) {
                        $again[$entry['line_id']] = $entry['qty'];
                    }
                }
                ksort($first);
                ksort($again);
                if ($first !== $again) {
                    throw new ShipmentRefused(409, 'changed');
                }

                return ['replay' => true, 'shipment' => $earlier, 'complete' => Shipments::isComplete($order), 'number' => $order->number];
            }
            if (! $order->pickable) {
                throw new ShipmentRefused(409, 'not_pickable');
            }
            $count = Shipments::countPerOrder([$order->id])[$order->id] ?? 0;
            if ($count !== $shipmentCount) {
                throw new ShipmentRefused(409, 'changed');
            }
            if ($this->orders->hasOpenSupplement($order->id)) {
                throw new ShipmentRefused(409, 'supplement_unpaid');
            }
            if ($order->pickingStartedAt !== null && $order->pickedAt === null && ! self::roundShipped($order)
                && $order->pickingStartedBy !== $actor->id && ! $takeOver && ! $actor->hasRight('voorraad.volledig')) {
                throw new ShipmentRefused(409, 'picking_taken', ['picker' => self::pickerNames([$order])[$order->pickingStartedBy ?? ''] ?? null]);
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
                if ($line->articleId === null && self::hasStockLine($order, $shipped)) {
                    // Labour, discount and free-text lines only ship with the last stock line, never on their own.
                    throw new ShipmentRefused(422, 'unknown_line');
                }
                $remaining = $line->qty - ($shipped[$line->id] ?? 0);
                if ($entry['qty'] > $remaining) {
                    throw new ShipmentRefused(422, 'too_many', ['line_id' => $line->id], ['code' => $line->code, 'remaining' => $remaining]);
                }
                if ($entry['qty'] > 0) {
                    $wanted[$line->id] = $entry['qty'];
                }
            }
            $wanted = $this->withNonStockLines($order, $shipped, $wanted);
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
            if (! $order->allowPartial && ! $complete) {
                throw new ShipmentRefused(409, 'partial_not_allowed');
            }
            $this->logBackorder($order, $wanted, $shipped, $reasons, $actor);
            if ($count > 0) {
                $this->go->settle($order, $trackingCode);
            }
            $shipment = Shipments::create($order, $count + 1, $wanted, $actor, $clientId, $trackingCode);
            $this->stock->issue($order->id, $order->number, array_filter($out, static fn (int $qty): bool => $qty > 0), $left, $actor);
            if ($complete) {
                if (! $this->orders->markShipped($order->id)) {
                    // The order left `nieuw` meanwhile: roll back shipment and stock booking.
                    throw new ShipmentRefused(409, 'changed');
                }
            }
            if ($order->pickingStartedAt !== null) {
                $this->orders->setPicking($order->id, $order->pickingStartedAt, $order->pickingStartedBy, $complete ? ($order->pickedAt ?? now()->toImmutable()) : null);
            }

            return ['replay' => false, 'shipment' => $shipment, 'shipment_number' => $count + 1, 'complete' => $complete, 'number' => $order->number, 'order_id' => $order->id, 'pieces' => array_sum($wanted)];
        });

        if ($result['replay']) {
            return ['shipment' => $result['shipment'], 'complete' => $result['complete'], 'number' => $result['number']];
        }

        $this->audit->record('orderpick.picked', $actor->id, ['order' => $result['number'], 'shipment' => $result['shipment_number'], 'pieces' => $result['pieces'], 'complete' => $result['complete']]);
        ShipmentCreated::dispatch($result['order_id']);
        if ($result['complete']) {
            OrderShipped::dispatch($result['order_id']);
        }

        return ['shipment' => $result['shipment'], 'complete' => $result['complete'], 'number' => $result['number']];
    }

    /**
     * Adds the lines without a stock article (labour, discount, free code) to a pick as soon as no stock line stays
     * behind: they ship with the last shipment and never book stock (TAK-0097).
     *
     * @param  array<string, int>  $shipped
     * @param  array<string, int>  $wanted  line id => pieces
     * @return array<string, int>
     */
    private function withNonStockLines(PickOrder $order, array $shipped, array $wanted): array
    {
        if (! self::hasStockLine($order, $shipped)) {
            // Only labour, discount or free text: the picker confirms those lines himself.
            return $wanted;
        }
        $extra = [];
        foreach ($order->lines as $line) {
            $left = $line->qty - ($shipped[$line->id] ?? 0) - ($wanted[$line->id] ?? 0);
            if ($line->articleId !== null) {
                if ($left > 0) {
                    return $wanted;
                }

                continue;
            }
            if ($left > 0) {
                $extra[$line->id] = $left;
            }
        }

        return $wanted + $extra;
    }

    /**
     * The backorder history of an order (newest first): what stayed behind, why, who and when.
     *
     * @return list<array{line_code: string, line_name: string, qty: int, reason: string, actor_name: string, at: string, stock_before: int|null, stock_after: int|null}>
     */
    private function backorderLog(PickOrder $order): array
    {
        $names = [];
        foreach ($order->lines as $line) {
            $names[$line->id] = ['code' => $line->code, 'name' => $line->name];
        }
        // The picker works blind: stock numbers only go to someone with the full level of Voorraad.
        $seeStock = (bool) auth()->user()?->hasRight('voorraad.volledig');
        $log = [];
        foreach (BackorderEntry::query()->where('web_order_id', $order->id)->orderByDesc('created_at')->limit(100)->get() as $entry) {
            $log[] = [
                'line_code' => $names[$entry->web_order_line_id]['code'] ?? '', 'line_name' => $names[$entry->web_order_line_id]['name'] ?? '',
                'qty' => $entry->qty, 'reason' => $entry->reason, 'actor_name' => $entry->actor_name,
                'at' => $entry->created_at?->toIso8601String() ?? '', 'stock_before' => $seeStock ? $entry->stock_before : null, 'stock_after' => $seeStock ? $entry->stock_after : null,
            ];
        }

        return $log;
    }

    /**
     * Writes the backorder log for every line that does not get its full remaining quantity now. When the stock was
     * wrong, the stock is first corrected to what the picker counted (never lower than what is in this shipment).
     *
     * @param  array<string, int>  $wanted  line id => pieces in this shipment
     * @param  array<string, int>  $shipped
     * @param  array<string, array{reason: string, actual_stock: int|null}>  $reasons
     *
     * @throws ShipmentRefused
     */
    private function logBackorder(PickOrder $order, array $wanted, array $shipped, array $reasons, User $actor): void
    {
        $corrected = [];
        foreach ($order->lines as $line) {
            $left = $line->qty - ($shipped[$line->id] ?? 0) - ($wanted[$line->id] ?? 0);
            if ($left <= 0 || $line->articleId === null) {
                continue;
            }
            $reason = $reasons[$line->id]['reason'] ?? BackorderEntry::REASON_SHORT;
            $actual = $reasons[$line->id]['actual_stock'] ?? null;
            if ($reason === BackorderEntry::REASON_WRONG && $actual === null) {
                throw new ShipmentRefused(422, 'actual_stock_required', ['line_id' => $line->id], ['code' => $line->code]);
            }
            $before = null;
            $after = null;
            if ($reason === BackorderEntry::REASON_WRONG && ! isset($corrected[$line->articleId])) {
                // Correcting the stock is a stock action: the picker role alone may not do it.
                if (! $actor->hasRight('voorraad.correctie')) {
                    throw new ShipmentRefused(403, 'stock_right');
                }
                $inShipment = 0;
                foreach ($order->lines as $other) {
                    if ($other->articleId === $line->articleId) {
                        $inShipment += ($wanted[$other->id] ?? 0) * $other->stockPer;
                    }
                }
                // Pieces of a composed product beyond the counted ones are made from the parts (Melding: TAK-0373).
                if ($actual < $inShipment && ! isset($this->stock->snapshot([$line->articleId])[$line->articleId]['parts'])) {
                    throw new ShipmentRefused(422, 'actual_stock_low', ['line_id' => $line->id], ['code' => $line->code]);
                }
                $corrected[$line->articleId] = $this->stock->correct($line->articleId, $actual, $order->id, $order->number, $actor);
            }
            if (isset($corrected[$line->articleId])) {
                $before = $corrected[$line->articleId]['before'];
                $after = $corrected[$line->articleId]['after'];
            }
            BackorderEntry::query()->create([
                'web_order_id' => $order->id, 'web_order_line_id' => $line->id, 'qty' => $left, 'reason' => $reason,
                'actor_id' => $actor->id, 'actor_name' => mb_substr($actor->name, 0, 120), 'stock_before' => $before, 'stock_after' => $after,
            ]);
        }
    }

    /**
     * Per line (same index as the order): shipped so far, still to ship, how much of that can go now, and the base units
     * of a composed product that are not on the shelf and still have to be made (Melding: TAK-0373).
     *
     * @param  array<string, int>  $shipped
     * @param  array<string, array{on_hand: int, location: string, parts?: list<array{article_id: string, quantity: int, on_hand: int, location: string}>}>  $stock
     * @return list<array{shipped: int, remaining: int, ready: int, to_make: int}>
     */
    private static function progress(PickOrder $order, array $shipped, array $stock): array
    {
        $units = [];
        $parts = [];
        $assembled = [];
        foreach ($stock as $articleId => $row) {
            $units[$articleId] = $row['on_hand'] * Quantity::SCALE;
            foreach ($row['parts'] ?? [] as $part) {
                $parts[$articleId][] = ['article_id' => $part['article_id'], 'quantity' => $part['quantity']];
                $units[$part['article_id']] ??= $part['on_hand'];
                $assembled[$articleId] = $row['on_hand'];
            }
        }
        $budget = new StockBudget($units, $parts);
        $progress = [];
        // Loose articles first, as the reservation and the shipment do (StockBudget::takeAll).
        $composed = array_filter($order->lines, static fn (PickOrderLine $line): bool => isset($parts[$line->articleId ?? '']));
        foreach (array_diff_key($order->lines, $composed) + $composed as $index => $line) {
            $done = $shipped[$line->id] ?? 0;
            $remaining = max(0, $line->qty - $done);
            // A line without a stock article (labour, discount, free code) books no stock and is always deliverable.
            $ready = $line->articleId === null ? $remaining : 0;
            $toMake = 0;
            if ($line->articleId !== null && $remaining > 0) {
                $ready = $budget->take($line->articleId, $remaining, $line->stockPer)['pieces'];
                if (isset($assembled[$line->articleId])) {
                    $toMake = max(0, $remaining * $line->stockPer - $assembled[$line->articleId]);
                    $assembled[$line->articleId] = max(0, $assembled[$line->articleId] - $remaining * $line->stockPer);
                }
            }
            $progress[$index] = ['shipped' => $done, 'remaining' => $remaining, 'ready' => $ready, 'to_make' => $toMake];
        }
        ksort($progress);

        return array_values($progress);
    }

    /**
     * The parts to fetch for the pieces that still have to be made, with where they lie.
     *
     * @param  list<array{article_id: string, quantity: int, on_hand: int, location: string}>  $parts
     * @param  array<string, array{code: string, name: string, unit: string, ean: string|null}>  $articles
     * @return list<array{code: string, name: string, unit: string, quantity: string, location: string, enough: bool}>
     */
    private static function partsToFetch(array $parts, int $toMake, array $articles): array
    {
        $rows = [];
        foreach ($parts as $part) {
            $article = $articles[$part['article_id']] ?? null;
            $rows[] = [
                'code' => $article['code'] ?? '', 'name' => $article['name'] ?? '', 'unit' => $article['unit'] ?? '',
                'quantity' => Quantity::format($part['quantity'] * $toMake), 'location' => $part['location'],
                'enough' => $part['on_hand'] >= $part['quantity'] * $toMake,
            ];
        }

        return $rows;
    }

    /**
     * Whether the order has a line with a stock article. With `$shipped` only stock lines that still have
     * pieces to ship count, so an order whose stock is all shipped lets the picker finish the labour lines.
     *
     * @param  array<string, int>|null  $shipped  line id => pieces already shipped
     */
    private static function hasStockLine(PickOrder $order, ?array $shipped = null): bool
    {
        foreach ($order->lines as $line) {
            if ($line->articleId !== null && ($shipped === null || $line->qty - ($shipped[$line->id] ?? 0) > 0)) {
                return true;
            }
        }

        return false;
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
