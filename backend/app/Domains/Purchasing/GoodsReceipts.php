<?php

namespace App\Domains\Purchasing;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Suppliers\SupplierDirectory;

/**
 * Goods receipt in the orderpick app (ADR 0141): the warehouse picks an ordered order (or scans the order number, the
 * supplier reference or an article), scans the articles and confirms the quantities. Booking is `PurchaseOrders::receive`
 * (all or nothing, `seen` guards a repeated tap). Everything here is without prices or amounts: only what is needed to
 * count and scan. Open backorders of web orders need no release: what is ready is calculated from the stock.
 */
final class GoodsReceipts
{
    /** Most orders a lookup returns. */
    public const int LOOKUP_LIMIT = 20;

    public function __construct(
        private readonly SupplierDirectory $suppliers,
        private readonly ArticleDirectory $articles,
        private readonly StockGateway $stock,
    ) {}

    /**
     * The orders that can be received: earliest expected date first, then the oldest order.
     *
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $orders = PurchaseOrder::query()->atWarehouse()->whereIn('status', self::receivable())
            ->orderByRaw('expected_on asc nulls last')->orderBy('ordered_at')->orderBy('number')->limit(200)->get();

        return $this->summaries(array_values($orders->all()));
    }

    /**
     * The orders a scanned code points at: first the order number or the supplier reference, otherwise an article (EAN,
     * code or supplier number) that still has a quantity open on an order.
     *
     * @return array{kind: string, orders: list<array<string, mixed>>}
     */
    public function lookup(string $scanned): array
    {
        $code = mb_strtoupper(trim((string) preg_replace('/[\x00-\x1f\x7f]/', '', $scanned)));
        $code = mb_substr($code, 0, 80);
        if ($code === '') {
            return ['kind' => 'none', 'orders' => []];
        }
        $kind = 'order';
        $orders = PurchaseOrder::query()->atWarehouse()->whereIn('status', self::receivable())
            ->where(fn ($match) => $match->whereRaw('upper(number) = ?', [$code])->orWhereRaw('upper(supplier_reference) = ?', [$code]))
            ->limit(self::LOOKUP_LIMIT)->get();
        if ($orders->isEmpty()) {
            $kind = 'article';
            $articleIds = $this->articles->idsByEan($code);
            $orderIds = PurchaseOrderLine::query()->whereColumn('received_quantity', '<', 'quantity')
                ->where(fn ($match) => $match->whereRaw('upper(code) = ?', [$code])->orWhereRaw('upper(supplier_sku) = ?', [$code])->orWhereIn('article_id', $articleIds))
                ->pluck('order_id')->unique()->values()->all();
            $orders = PurchaseOrder::query()->atWarehouse()->whereIn('id', $orderIds)->whereIn('status', self::receivable())->orderBy('number')->limit(self::LOOKUP_LIMIT)->get();
        }
        if ($orders->isEmpty()) {
            return ['kind' => 'none', 'orders' => []];
        }

        return ['kind' => $kind, 'orders' => $this->summaries(array_values($orders->all()))];
    }

    /**
     * One order to receive: the lines with ordered, received and open quantity, the warehouse location and the codes a
     * scan can match, open lines first and then on location.
     *
     * @return array<string, mixed>
     *
     * @throws PurchasingConflict when the order is not open for receipt
     */
    public function detail(PurchaseOrder $order): array
    {
        $this->assertReceivable($order);
        $lines = PurchaseOrderLine::query()->where('order_id', $order->id)->orderBy('position')->orderBy('id')->get();
        $articleIds = Ids::list($lines->map(fn (PurchaseOrderLine $line): string => $line->article_id)->all());
        $articles = $this->articles->byIds($articleIds);
        $locations = $this->stock->locations($articleIds);

        $rows = [];
        foreach ($lines as $line) {
            $article = $articles[$line->article_id] ?? null;
            $codes = array_values(array_unique(array_filter([$article['ean'] ?? '', $line->code, $line->supplier_sku], static fn (?string $code): bool => $code !== null && $code !== '')));
            $rows[] = [
                'id' => $line->id, 'code' => $line->code, 'name' => $line->name, 'unit' => $line->unit, 'supplier_sku' => $line->supplier_sku,
                'location' => $locations[$line->article_id] ?? '',
                'ordered' => Quantity::format($line->quantityUnits()), 'received' => Quantity::format($line->receivedUnits()), 'open' => Quantity::format($line->openUnits()),
                'open_units' => $line->openUnits(), 'scan_codes' => $codes,
            ];
        }
        usort($rows, static function (array $left, array $right): int {
            $leftDone = (int) ($left['open_units'] <= 0);
            $rightDone = (int) ($right['open_units'] <= 0);
            if ($leftDone !== $rightDone) {
                return $leftDone <=> $rightDone;
            }
            if (($left['location'] === '') !== ($right['location'] === '')) {
                return $left['location'] === '' ? 1 : -1;
            }

            return strnatcasecmp($left['location'], $right['location']) ?: strcasecmp($left['name'], $right['name']);
        });
        foreach ($rows as &$row) {
            unset($row['open_units']);
        }

        return [...$this->summaries([$order])[0], 'lines' => $rows];
    }

    /**
     * Refuses an order that is not open for receipt here: wrong status, or a supplier delivery to the customer (409
     * `not_receivable`), whose goods never enter our stock.
     *
     * @throws PurchasingConflict
     */
    public function assertReceivable(PurchaseOrder $order): void
    {
        $atWarehouse = $order->web_order_id === null || $order->delivery_kind === PurchaseOrder::TO_WAREHOUSE;
        if (! $atWarehouse || ! in_array($order->status, self::receivable(), true)) {
            throw new PurchasingConflict('not_receivable', PurchasingText::get('only_ordered_receive'));
        }
    }

    /**
     * @return list<string>
     */
    private static function receivable(): array
    {
        return [PurchaseOrder::ORDERED, PurchaseOrder::PARTLY_RECEIVED];
    }

    /**
     * Summaries of orders without amounts: supplier, reference, expected date, number of lines, pieces still open.
     *
     * @param  list<PurchaseOrder>  $orders
     * @return list<array<string, mixed>>
     */
    private function summaries(array $orders): array
    {
        $ids = array_map(static fn (PurchaseOrder $order): string => $order->id, $orders);
        $lines = [];
        foreach (PurchaseOrderLine::query()->select(['order_id', 'quantity', 'received_quantity'])->whereIn('order_id', $ids)->get() as $line) {
            $lines[$line->order_id][] = $line;
        }
        $names = $this->suppliers->names(Ids::list(array_map(static fn (PurchaseOrder $order): string => $order->supplier_id, $orders)));
        $rows = [];
        foreach ($orders as $order) {
            $open = 0;
            foreach ($lines[$order->id] ?? [] as $line) {
                $open += $line->openUnits();
            }
            $rows[] = [
                'id' => $order->id, 'number' => $order->number, 'supplier_name' => $names[$order->supplier_id] ?? '', 'supplier_reference' => $order->supplier_reference,
                'expected_on' => $order->expected_on?->format('Y-m-d'), 'ordered_at' => $order->ordered_at?->toIso8601String(),
                'line_count' => count($lines[$order->id] ?? []), 'open_quantity' => Quantity::format($open), 'partial' => $order->status === PurchaseOrder::PARTLY_RECEIVED,
            ];
        }

        return $rows;
    }
}
