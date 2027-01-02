<?php

namespace App\Domains\Purchasing;

use App\Domains\Articles\PurchasePrices;
use App\Domains\Purchasing\CustomerOrders\DeliveryAddress;
use App\Domains\Purchasing\DeliveryLocations\DeliveryLocations;
use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creating, changing and handling purchase orders (ADR 0035). Every change runs in one transaction; a receipt first
 * checks everything and only then books, so a refusal leaves nothing half written.
 *
 * Preferred above backup: the price of an article belongs to its preferred supplier (or the first supplier when none
 * is marked). An order at any other supplier, linked or not, is a backup order: the line shows the extra cost and a
 * receipt never changes the purchase or sale price of the article (the cost layer does keep the real price). Only an
 * article without suppliers follows every receipt.
 */
final class PurchaseOrders
{
    /** At most this many lines per order. */
    public const int MAX_LINES = 500;

    public function __construct(
        private readonly PurchasePrices $articles,
        private readonly SupplierDirectory $suppliers,
        private readonly StockGateway $stock,
        private readonly ReceivedPrices $prices,
        private readonly DeliveryLocations $locations,
    ) {}

    /**
     * The purchase orders behind the sources of stock movements (Melding: TAK-0543).
     *
     * @param  list<string>  $numbers
     * @return array<string, string> id by number
     */
    public function idsByNumber(array $numbers): array
    {
        $ids = [];
        foreach ($numbers === [] ? [] : PurchaseOrder::query()->select(['id', 'number'])->whereIn('number', $numbers)->get() as $order) {
            $ids[$order->number] = $order->id;
        }

        return $ids;
    }

    /** The number of an order; null when it does not exist here. */
    public function numberOf(string $id): ?string
    {
        return PurchaseOrder::query()->select(['id', 'number'])->find($id)?->number;
    }

    /**
     * Creates an order with its lines; it goes to the own location of its supplier, else the default (Melding: TAK-0651).
     *
     * @param  array{supplier_id: string, expected_on: string|null, notes: string, supplier_reference: string, lines: list<array{article_id: string, quantity: string, unit_cost_cents: int|null, supplier_sku: string, pack_name?: string, pack_qty?: int|null}>}  $input
     */
    public function create(array $input, ?string $actorId, string $origin = PurchaseOrder::MANUAL): PurchaseOrder
    {
        return DB::transaction(function () use ($input, $actorId, $origin): PurchaseOrder {
            $rows = $this->prepareLines($input['supplier_id'], $input['lines']);
            $location = $this->locations->forSupplier($input['supplier_id']);
            $order = PurchaseOrder::query()->create([
                'number' => $this->nextNumber(),
                'supplier_id' => $input['supplier_id'],
                'status' => PurchaseOrder::CONCEPT,
                'origin' => $origin,
                'expected_on' => $input['expected_on'],
                'notes' => $input['notes'],
                'supplier_reference' => $input['supplier_reference'],
                'created_by' => $actorId,
                ...($location === null ? [] : $this->locations->delivery($location)),
            ]);
            $this->writeLines($order, $rows);

            return $order;
        });
    }

    /**
     * Changes a concept (supplier, date, notes and lines). An automatic proposal becomes manual: the refresh leaves it
     * alone from then on.
     *
     * @param  array{supplier_id: string, expected_on: string|null, notes: string, supplier_reference: string, lines: list<array{article_id: string, quantity: string, unit_cost_cents: int|null, supplier_sku: string, pack_name?: string, pack_qty?: int|null}>}  $input
     */
    public function update(PurchaseOrder $order, array $input): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $input): PurchaseOrder {
            $order = $this->locked($order);
            if ($order->status !== PurchaseOrder::CONCEPT) {
                throw new PurchasingConflict('status', PurchasingText::get('only_concept_change'));
            }
            $rows = $this->prepareLines($input['supplier_id'], $input['lines'], $order->supplier_id);
            $own = $order->supplier_id !== $input['supplier_id'] && $order->delivery_location_id !== null ? $this->locations->forSupplier($order->supplier_id) : null;
            $order->fill([
                // Another supplier brings its own location, unless somebody chose another one by hand.
                ...($own !== null && $own->id === $order->delivery_location_id ? $this->locations->delivery($this->locations->forSupplier($input['supplier_id'])) : []),
                'supplier_id' => $input['supplier_id'],
                'expected_on' => $input['expected_on'],
                'notes' => $input['notes'],
                'supplier_reference' => $input['supplier_reference'],
                'origin' => in_array($order->origin, [PurchaseOrder::RECEIPT, PurchaseOrder::CUSTOMER_ORDER], true) ? $order->origin : PurchaseOrder::MANUAL,
            ])->save();
            $this->writeLines($order, $rows);

            return $order;
        });
    }

    /** Puts a concept on ordered. */
    public function place(PurchaseOrder $order): PurchaseOrder
    {
        return DB::transaction(function () use ($order): PurchaseOrder {
            $order = $this->locked($order);
            if ($order->status !== PurchaseOrder::CONCEPT) {
                throw new PurchasingConflict('status', PurchasingText::get('only_concept_place'));
            }
            if (! PurchaseOrderLine::query()->where('order_id', $order->id)->exists()) {
                throw new PurchasingConflict('empty', PurchasingText::get('no_lines'));
            }
            // The supplier of a customer order never gets half an address (Melding: TAK-0661).
            $missing = $order->web_order_id === null ? [] : DeliveryAddress::missing($order->delivery_to, $order->delivery_kind !== PurchaseOrder::TO_WAREHOUSE);
            if ($missing !== []) {
                throw new PurchasingConflict('address_incomplete', PurchasingText::get('customer_order.delivery_incomplete', ['fields' => DeliveryAddress::labels($missing)]));
            }
            $order->forceFill(['status' => PurchaseOrder::ORDERED, 'ordered_at' => now()])->save();

            return $order;
        });
    }

    /** Closes a partly received order: the rest will not come. */
    public function close(PurchaseOrder $order): PurchaseOrder
    {
        return DB::transaction(function () use ($order): PurchaseOrder {
            $order = $this->locked($order);
            if ($order->status !== PurchaseOrder::PARTLY_RECEIVED) {
                throw new PurchasingConflict('status', PurchasingText::get('only_partly_close'));
            }
            $order->forceFill(['status' => PurchaseOrder::RECEIVED, 'closed_at' => now()])->save();

            return $order;
        });
    }

    /**
     * Finishes an order the supplier delivered straight to the customer or another address (Melding: TAK-0532): every line
     * counts as delivered. Nothing reaches our stock and no purchase price changes.
     */
    public function deliver(PurchaseOrder $order): PurchaseOrder
    {
        return DB::transaction(function () use ($order): PurchaseOrder {
            $order = $this->locked($order);
            if ($order->status !== PurchaseOrder::ORDERED || $order->toWarehouse()) {
                throw new PurchasingConflict('status', PurchasingText::get('only_direct_deliver'));
            }
            PurchaseOrderLine::query()->where('order_id', $order->id)->update(['received_quantity' => DB::raw('quantity')]);
            $order->forceFill(['status' => PurchaseOrder::RECEIVED, 'closed_at' => now()])->save();

            return $order;
        });
    }

    /** Cancels an order that has received nothing yet (concept or ordered). */
    public function cancel(PurchaseOrder $order): PurchaseOrder
    {
        return DB::transaction(function () use ($order): PurchaseOrder {
            $order = $this->locked($order);
            if (! in_array($order->status, [PurchaseOrder::CONCEPT, PurchaseOrder::ORDERED], true)) {
                throw new PurchasingConflict('status', PurchasingText::get('only_open_cancel'));
            }
            $order->forceFill(['status' => PurchaseOrder::CANCELLED, 'closed_at' => now()])->save();

            return $order;
        });
    }

    /** Throws a concept away with its lines. */
    public function delete(PurchaseOrder $order): void
    {
        DB::transaction(function () use ($order): void {
            $order = $this->locked($order);
            if ($order->status !== PurchaseOrder::CONCEPT) {
                throw new PurchasingConflict('status', PurchasingText::get('only_concept_delete'));
            }
            $order->delete();
        });
    }

    /**
     * Books a receipt on an ordered order, all or nothing. Every entry tells `seen`: the received quantity the caller
     * knew. When that differs (someone received meanwhile, a repeated tap, a second tab) nothing happens (409
     * `changed`), so nothing is ever booked twice. More than is still open needs `allowOver` (409 `over_received`).
     *
     * @param  list<array{line_id: string, quantity: string, seen: string}>  $entries
     */
    public function receive(PurchaseOrder $order, array $entries, bool $allowOver, ?string $actorId): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $entries, $allowOver, $actorId): PurchaseOrder {
            $order = $this->locked($order);
            if (! in_array($order->status, [PurchaseOrder::ORDERED, PurchaseOrder::PARTLY_RECEIVED], true)) {
                throw new PurchasingConflict('status', PurchasingText::get('only_ordered_receive'));
            }
            // A supplier delivery straight to the customer never reaches our stock (same guard as the orderpick receipt).
            if (! $order->toWarehouse()) {
                throw new PurchasingConflict('not_receivable', PurchasingText::get('delivered_elsewhere'));
            }
            $this->book($order, $this->checkEntries($order, $entries, $allowOver), $actorId);

            return $order;
        });
    }

    /**
     * Creates an order and receives all of it at once (a packing slip or invoice of goods that are already here).
     * All or nothing: on any refusal the order is not created either.
     *
     * @param  array{supplier_id: string, expected_on: string|null, notes: string, supplier_reference: string, lines: list<array{article_id: string, quantity: string, unit_cost_cents: int|null, supplier_sku: string, pack_name?: string, pack_qty?: int|null}>}  $input
     */
    public function createReceived(array $input, ?string $actorId): PurchaseOrder
    {
        return DB::transaction(function () use ($input, $actorId): PurchaseOrder {
            $order = $this->create($input, $actorId, PurchaseOrder::RECEIPT);
            $order->forceFill(['status' => PurchaseOrder::ORDERED, 'ordered_at' => now()])->save();
            $checked = [];
            foreach (PurchaseOrderLine::query()->where('order_id', $order->id)->get() as $line) {
                $checked[] = ['line' => $line, 'units' => $line->quantityUnits()];
            }
            $this->book($order, $checked, $actorId);

            return $order;
        });
    }

    /**
     * What is still to come per article: open quantity of orders in concept, ordered or partly received. An order for a
     * customer order counts only when it is delivered to our warehouse.
     *
     * @param  list<string>|null  $articleIds  null = all articles
     * @return array<string, int> article id to open quantity in 1/10000 units
     */
    public function incomingUnits(?array $articleIds, bool $excludeProposals = false): array
    {
        if ($articleIds === []) {
            return [];
        }
        $query = PurchaseOrderLine::query()
            ->join('purchase_orders', function (JoinClause $join): void {
                $join->on('purchase_orders.id', '=', 'purchase_order_lines.order_id')
                    ->on('purchase_orders.tenant_id', '=', 'purchase_order_lines.tenant_id');
            })
            ->whereIn('purchase_orders.status', PurchaseOrder::OPEN_STATUSES)
            // A supplier delivery straight to the customer (Melding: TAK-0022) never reaches our stock.
            ->where(fn ($match) => $match->whereNull('purchase_orders.web_order_id')->orWhere('purchase_orders.delivery_kind', PurchaseOrder::TO_WAREHOUSE))
            ->select(['purchase_order_lines.article_id', 'purchase_order_lines.quantity', 'purchase_order_lines.received_quantity']);
        if ($excludeProposals) {
            $query->whereNot(fn ($match) => $match->where('purchase_orders.status', PurchaseOrder::CONCEPT)->where('purchase_orders.origin', PurchaseOrder::PROPOSAL));
        }
        if ($articleIds !== null) {
            $query->whereIn('purchase_order_lines.article_id', $articleIds);
        }
        $incoming = [];
        foreach ($query->get() as $line) {
            $open = $line->openUnits();
            if ($open > 0) {
                $incoming[$line->article_id] = ($incoming[$line->article_id] ?? 0) + $open;
            }
        }

        return $incoming;
    }

    /**
     * Checks supplier and articles of an order and makes the line rows with their snapshot. The unit cost falls back
     * to the price of this supplier at the article, then the purchase price of the article.
     *
     * A line can be a purchase pack of the supplier (Melding: TAK-0030): `pack_name` with `pack_qty` pieces per pack.
     * Quantity and unit cost stay per piece; an empty price or supplier number then comes from that pack.
     *
     * @param  list<array{article_id: string, quantity: string, unit_cost_cents: int|null, supplier_sku: string, pack_name?: string, pack_qty?: int|null}>  $lines
     * @return list<array{article_id: string, code: string, name: string, unit: string, supplier_sku: string, quantity: string, unit_cost_cents: int|null, pack_name: string, pack_qty: int|null, supplier_product_name: string, supplier_note: string}>
     */
    public function prepareLines(string $supplierId, array $lines, ?string $currentSupplierId = null): array
    {
        $supplier = $this->suppliers->find($supplierId);
        if ($supplier === null) {
            throw ValidationException::withMessages(['supplier_id' => [PurchasingText::get('supplier_missing')]]);
        }
        if ($supplier['archived'] && $supplierId !== $currentSupplierId) {
            throw ValidationException::withMessages(['supplier_id' => [PurchasingText::get('supplier_archived')]]);
        }

        $ids = array_values(array_unique(array_column($lines, 'article_id')));
        $keys = [];
        foreach ($lines as $line) {
            // One line per article and pack; two packs may share a name (box of 10 and box of 40), so the content counts too.
            $name = mb_strtolower($line['pack_name'] ?? '');
            $keys[$line['article_id'].'|'.$name.'|'.($name === '' ? '' : (string) ($line['pack_qty'] ?? ''))] = true;
        }
        if (count($keys) !== count($lines)) {
            throw ValidationException::withMessages(['lines' => [PurchasingText::get('article_twice')]]);
        }
        $articles = $this->articles->articles($ids);
        $links = $this->articles->supplierLinks($ids);
        $packs = $this->articles->supplierPacks($supplierId, $ids);
        $rows = [];
        foreach ($lines as $index => $line) {
            $article = $articles[$line['article_id']] ?? null;
            $field = "lines.{$index}.article_id";
            $packName = $line['pack_name'] ?? '';
            $packQty = $packName === '' ? null : ($line['pack_qty'] ?? null);
            if ($packName !== '' && ($packQty === null || $packQty < 2)) {
                throw ValidationException::withMessages(["lines.{$index}.pack_qty" => [PurchasingText::get('pack_qty')]]);
            }
            if ($article === null) {
                throw ValidationException::withMessages([$field => [PurchasingText::get('article_missing')]]);
            }
            if ($article['is_group']) {
                throw ValidationException::withMessages([$field => [PurchasingText::get('article_group', ['code' => $article['code']])]]);
            }
            if (! $article['bookable']) {
                throw ValidationException::withMessages([$field => [PurchasingText::get('article_archived', ['code' => $article['code']])]]);
            }
            $link = null;
            foreach ($links[$article['id']] ?? [] as $candidate) {
                if ($candidate['supplier_id'] === $supplierId) {
                    $link = $candidate;
                }
            }
            $pack = null;
            foreach ($packs[$article['id']] ?? [] as $candidate) {
                if ($packName !== '' && $candidate['qty'] === $packQty && mb_strtolower($candidate['name']) === mb_strtolower($packName)) {
                    $pack = $candidate;
                }
            }
            $packCost = $pack !== null && $pack['cost_price_cents'] !== null ? (int) round($pack['cost_price_cents'] / $pack['qty']) : null;
            $packSku = $pack !== null && $pack['supplier_sku'] !== '' ? $pack['supplier_sku'] : null;
            $rows[] = [
                'article_id' => $article['id'],
                'code' => $article['code'],
                'name' => $article['name'],
                'unit' => $article['unit'],
                'supplier_sku' => $line['supplier_sku'] !== '' ? $line['supplier_sku'] : ($packSku ?? $link['supplier_sku'] ?? ''),
                'quantity' => Quantity::format(Quantity::toUnits($line['quantity'])),
                'unit_cost_cents' => $line['unit_cost_cents'] ?? $packCost ?? $link['cost_price_cents'] ?? $article['cost_price_cents'],
                'pack_name' => $packName,
                'pack_qty' => $packQty,
                'supplier_product_name' => $link['supplier_product_name'] ?? '',
                'supplier_note' => $link['supplier_note'] ?? '',
            ];
        }

        return $rows;
    }

    /**
     * Replaces the lines of an order.
     *
     * @param  list<array{article_id: string, code: string, name: string, unit: string, supplier_sku: string, quantity: string, unit_cost_cents: int|null, pack_name: string, pack_qty: int|null, supplier_product_name: string, supplier_note: string}>  $rows
     */
    public function writeLines(PurchaseOrder $order, array $rows): void
    {
        PurchaseOrderLine::query()->where('order_id', $order->id)->delete();
        foreach ($rows as $position => $row) {
            PurchaseOrderLine::query()->create([...$row, 'order_id' => $order->id, 'position' => $position, 'received_quantity' => '0']);
        }
        $order->touch();
    }

    /**
     * For which articles of the list the supplier is a backup (the article has suppliers and another one leads), with the preferred supplier and its price.
     *
     * @param  list<string>  $articleIds
     * @return array<string, array{supplier_id: string, cost_price_cents: int|null}>
     */
    public function backups(string $supplierId, array $articleIds): array
    {
        return $this->backupsBySupplier([$supplierId => $articleIds])[$supplierId] ?? [];
    }

    /**
     * The same for several orders at once, with one query for the links (and one for the articles when needed).
     *
     * @param  array<string, list<string>>  $articleIdsBySupplier  supplier id to the article ids on its order
     * @return array<string, array<string, array{supplier_id: string, cost_price_cents: int|null}>>
     */
    public function backupsBySupplier(array $articleIdsBySupplier): array
    {
        $allIds = array_values(array_unique(array_merge([], ...array_values($articleIdsBySupplier))));
        $links = $this->articles->supplierLinks($allIds);
        $articles = null;
        $backups = [];
        foreach ($articleIdsBySupplier as $supplierId => $articleIds) {
            foreach ($articleIds as $articleId) {
                $articleLinks = $links[$articleId] ?? [];
                if ($articleLinks === [] || $articleLinks[0]['supplier_id'] === $supplierId) {
                    continue;
                }
                $articles ??= $this->articles->articles($allIds);
                $backups[$supplierId][$articleId] = [
                    'supplier_id' => $articleLinks[0]['supplier_id'],
                    'cost_price_cents' => $articleLinks[0]['cost_price_cents'] ?? ($articles[$articleId]['cost_price_cents'] ?? null),
                ];
            }
        }

        return $backups;
    }

    /**
     * Checks the received quantities against the lines (and `seen`) before anything is booked.
     *
     * @param  list<array{line_id: string, quantity: string, seen: string}>  $entries
     * @return list<array{line: PurchaseOrderLine, units: int}>
     */
    private function checkEntries(PurchaseOrder $order, array $entries, bool $allowOver): array
    {
        $lines = PurchaseOrderLine::query()->where('order_id', $order->id)->get()->keyBy('id');
        $seenIds = [];
        $checked = [];
        foreach ($entries as $index => $entry) {
            $line = $lines->get($entry['line_id']);
            if (! $line instanceof PurchaseOrderLine) {
                throw ValidationException::withMessages(["lines.{$index}.line_id" => [PurchasingText::get('line_missing')]]);
            }
            if (isset($seenIds[$line->id])) {
                throw ValidationException::withMessages(["lines.{$index}.line_id" => [PurchasingText::get('line_twice')]]);
            }
            $seenIds[$line->id] = true;
            if (Quantity::toUnits($entry['seen']) !== $line->receivedUnits()) {
                throw new PurchasingConflict('changed', PurchasingText::get('changed'));
            }
            $units = Quantity::toUnits($entry['quantity']);
            if ($units > $line->openUnits() && ! $allowOver) {
                throw new PurchasingConflict('over_received', PurchasingText::get('over_received', ['name' => $line->name, 'open' => Quantity::format($line->openUnits())]));
            }
            $checked[] = ['line' => $line, 'units' => $units];
        }

        return $checked;
    }

    /**
     * Books checked quantities: stock up with the unit cost of the line, purchase price of the article along when the
     * supplier is not a backup, received quantities and status of the order.
     *
     * @param  list<array{line: PurchaseOrderLine, units: int}>  $checked
     */
    private function book(PurchaseOrder $order, array $checked, ?string $actorId): void
    {
        $source = 'inkoop:'.$order->number;
        $stockLines = [];
        foreach ($checked as $entry) {
            $stockLines[] = ['article_id' => $entry['line']->article_id, 'quantity' => Quantity::format($entry['units']), 'unit_cost_cents' => $entry['line']->unit_cost_cents];
        }
        $this->stock->receive($stockLines, $source, $actorId);

        $backups = $this->backups($order->supplier_id, array_values(array_unique(array_map(fn (array $entry): string => $entry['line']->article_id, $checked))));
        foreach ($checked as $entry) {
            $line = $entry['line'];
            if (! isset($backups[$line->article_id])) {
                $this->prices->follow($order, $line, $actorId, $source);
            }
            $line->received_quantity = Quantity::format($line->receivedUnits() + $entry['units']);
            $line->save();
        }

        $complete = PurchaseOrderLine::query()->where('order_id', $order->id)->get()->every(fn (PurchaseOrderLine $line): bool => $line->openUnits() === 0);
        $order->forceFill([
            'status' => $complete ? PurchaseOrder::RECEIVED : PurchaseOrder::PARTLY_RECEIVED,
            'closed_at' => $complete ? now() : null,
        ])->save();
    }

    /** The order again, locked for the rest of the transaction. */
    private function locked(PurchaseOrder $order): PurchaseOrder
    {
        return PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
    }

    /** The next number IO<year>-0001; an advisory lock keeps two orders at the same moment apart. */
    public function nextNumber(): string
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['purchase-order-number']);
        $prefix = 'IO'.now('Europe/Amsterdam')->format('Y').'-';
        $last = PurchaseOrder::query()->where('number', 'like', $prefix.'%')->orderByDesc('number')->value('number');
        $sequence = is_string($last) ? (int) substr($last, strlen($prefix)) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
