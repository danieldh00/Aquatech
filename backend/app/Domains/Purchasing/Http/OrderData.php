<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\CustomerOrders\CustomerOrderSupply;
use App\Domains\Purchasing\Ids;
use App\Domains\Purchasing\Parcels\ParcelSummary;
use App\Domains\Purchasing\Parcels\SupplierLinks;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderDocument;
use App\Domains\Purchasing\PurchaseOrderLine;
use App\Domains\Purchasing\PurchaseOrders;
use App\Domains\Purchasing\Quantity;
use App\Domains\Stock\Freight\FreightInvoices;
use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * The fields of a purchase order the API gives out: a summary for lists and the detail with lines. Amounts are
 * calculated here (ADR 0016); the screen only shows them.
 */
final class OrderData
{
    public function __construct(private readonly SupplierDirectory $suppliers, private readonly PurchaseOrders $orders, private readonly FreightInvoices $freight, private readonly SupplierLinks $links, private readonly CustomerOrderSupply $supply) {}

    /**
     * @param  Collection<int, PurchaseOrderLine>  $lines
     * @param  array<string, string>  $supplierNames
     * @return array<string, mixed>
     */
    public function summary(PurchaseOrder $order, Collection $lines, array $supplierNames): array
    {
        $total = null;
        $open = 0;
        foreach ($lines as $line) {
            if ($line->unit_cost_cents !== null) {
                $total = ($total ?? 0) + Quantity::amountCents($line->quantityUnits(), $line->unit_cost_cents);
            }
            $open += $line->openUnits();
        }

        return [
            'id' => $order->id,
            'number' => $order->number,
            'status' => $order->status,
            'origin' => $order->origin,
            'supplier' => ['id' => $order->supplier_id, 'name' => $supplierNames[$order->supplier_id] ?? ''],
            'expected_on' => $order->expected_on?->format('Y-m-d'),
            // How far the parcels are (Melding: TAK-0659); null without parcels and once the order is closed. Load `parcels` first.
            'tracking' => in_array($order->status, [PurchaseOrder::ORDERED, PurchaseOrder::PARTLY_RECEIVED], true) ? ParcelSummary::of($order->parcels) : null,
            'supplier_reference' => $order->supplier_reference,
            'created_at' => $order->created_at?->toIso8601String(),
            'ordered_at' => $order->ordered_at?->toIso8601String(),
            'closed_at' => $order->closed_at?->toIso8601String(),
            'line_count' => $lines->count(),
            'total_cents' => $total,
            'open_quantity' => Quantity::format($open),
        ];
    }

    /**
     * The supplier PDF kept with an order, without the PDF itself.
     *
     * @return array{name: string, size: int, created_at: string|null}
     */
    public static function documentView(PurchaseOrderDocument $document): array
    {
        return ['name' => $document->name, 'size' => $document->size, 'created_at' => $document->created_at?->toIso8601String()];
    }

    /**
     * The order with its lines; a line at a backup supplier tells the preferred supplier and the extra cost.
     *
     * @return array<string, mixed>
     */
    public function detail(PurchaseOrder $order): array
    {
        $received = in_array($order->status, [PurchaseOrder::PARTLY_RECEIVED, PurchaseOrder::RECEIVED], true);
        $detail = $this->details(new Collection([$order]))[0];
        $source = 'inkoop:'.$order->number;
        if ($received) {
            // Freight and cost including freight per line (TAK-0093): from the receipt layers of this order, per article.
            $perArticle = $this->freight->linesForSource($source);
            /** @var list<array<string, mixed>> $lines */
            $lines = $detail['lines'];
            $perLine = [];
            foreach ($lines as $line) {
                $articleId = is_string($line['article_id'] ?? null) ? $line['article_id'] : '';
                $perLine[$articleId] = ($perLine[$articleId] ?? 0) + 1;
            }
            foreach ($lines as $index => $line) {
                $articleId = is_string($line['article_id'] ?? null) ? $line['article_id'] : '';
                // The layers are per article: the same article on two lines cannot be split, so nothing is shown there.
                $entry = ($perLine[$articleId] ?? 0) > 1 ? null : ($perArticle[$articleId] ?? null);
                $lines[$index]['freight_cents'] = $entry === null ? null : $entry['freight_cents'];
                $lines[$index]['cost_incl_freight_cents'] = $entry === null || $entry['unknown'] || $entry['units'] <= 0 ? null : (int) round(($entry['purchase_cents'] + $entry['freight_cents']) * Quantity::SCALE / $entry['units']);
            }
            $detail['lines'] = $lines;
        }

        return [
            ...$detail,
            // The address "Adres van de klant" fills in on a concept (Melding: TAK-0661).
            'customer_delivery' => $this->supply->customerDelivery($order),
            // Freight in the cost price of what was received (ADR 0120): the amount on the slip and what the layers carry now.
            'freight' => $received ? ['declared_cents' => $order->freight_cents, 'note' => $order->freight_note, ...$this->freight->summaryForSource($source)] : null,
        ];
    }

    /**
     * The detail of several orders with a fixed number of queries, however many orders there are.
     *
     * @param  Collection<int, PurchaseOrder>  $orders
     * @return list<array<string, mixed>>
     */
    public function details(Collection $orders): array
    {
        if ($orders->isEmpty()) {
            return [];
        }
        // An order that was just changed has other parcels than it had.
        EloquentCollection::make($orders->all())->load('parcels');
        $linesByOrder = [];
        $orderIds = $orders->map(fn (PurchaseOrder $order): string => $order->id)->all();
        foreach (PurchaseOrderLine::query()->whereIn('order_id', $orderIds)->orderBy('position')->orderBy('id')->get() as $line) {
            $linesByOrder[$line->order_id][] = $line;
        }
        $articleIds = [];
        foreach ($orders as $order) {
            $ids = array_map(fn (PurchaseOrderLine $line): string => $line->article_id, $linesByOrder[$order->id] ?? []);
            $articleIds[$order->supplier_id] = Ids::list([...($articleIds[$order->supplier_id] ?? []), ...$ids]);
        }
        $backups = $this->orders->backupsBySupplier($articleIds);
        $supplierIds = $orders->map(fn (PurchaseOrder $order): string => $order->supplier_id)->all();
        foreach ($backups as $perArticle) {
            foreach ($perArticle as $backup) {
                $supplierIds[] = $backup['supplier_id'];
            }
        }
        $names = $this->suppliers->names(Ids::list($supplierIds));

        $documents = [];
        foreach (PurchaseOrderDocument::query()->select(PurchaseOrderDocument::COLUMNS)->whereIn('order_id', $orderIds)->get() as $document) {
            $documents[$document->order_id] = self::documentView($document);
        }

        $details = [];
        foreach ($orders as $order) {
            $lines = new Collection($linesByOrder[$order->id] ?? []);
            $orderBackups = $backups[$order->supplier_id] ?? [];
            $rows = [];
            foreach ($lines as $line) {
                $backup = $orderBackups[$line->article_id] ?? null;
                $extra = $backup === null || $backup['cost_price_cents'] === null || $line->unit_cost_cents === null ? null : $line->unit_cost_cents - $backup['cost_price_cents'];
                $rows[] = [
                    'id' => $line->id,
                    'article_id' => $line->article_id,
                    'code' => $line->code,
                    'name' => $line->name,
                    'unit' => $line->unit,
                    'supplier_sku' => $line->supplier_sku,
                    'supplier_product_name' => $line->supplier_product_name,
                    'supplier_note' => $line->supplier_note,
                    'pack' => $line->pack_name === '' || $line->pack_qty === null ? null : [
                        'name' => $line->pack_name,
                        'qty' => $line->pack_qty,
                        'count' => ($count = $line->packCountUnits()) === null ? null : Quantity::format($count),
                    ],
                    'quantity' => Quantity::format($line->quantityUnits()),
                    'received_quantity' => Quantity::format($line->receivedUnits()),
                    'open_quantity' => Quantity::format($line->openUnits()),
                    'unit_cost_cents' => $line->unit_cost_cents,
                    'amount_cents' => $line->unit_cost_cents === null ? null : Quantity::amountCents($line->quantityUnits(), $line->unit_cost_cents),
                    'backup' => $backup === null ? null : [
                        'preferred_supplier_name' => $names[$backup['supplier_id']] ?? '',
                        'extra_per_unit_cents' => $extra,
                        'extra_cents' => $extra === null ? null : Quantity::amountCents($line->quantityUnits(), $extra),
                    ],
                ];
            }
            $details[] = [...$this->summary($order, $lines, $names), ...CustomerOrderData::of($order, $this->links), 'notes' => $order->notes, 'document' => $documents[$order->id] ?? null, 'lines' => $rows];
        }

        return $details;
    }
}
