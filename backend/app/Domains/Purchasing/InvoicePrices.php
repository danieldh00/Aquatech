<?php

namespace App\Domains\Purchasing;

use App\Domains\Articles\Article;
use App\Domains\Articles\PurchasePrices;
use App\Domains\Stock\CostLayers;
use App\Domains\Stock\Freight\FreightInvoices;
use App\Domains\Stock\StockLayer;
use Illuminate\Support\Facades\DB;

/**
 * Puts confirmed prices of a later invoice through on a received order (Melding: TAK-0021, as in the old application):
 * the price on the order line, the purchase price of the received layers (what was already issued keeps its cost) and,
 * when this is the newest receipt of the article and the supplier is no backup, the purchase price of the article (the
 * sale price follows in price mode factor). Quantities never change here; a difference is corrected with a count or a
 * movement. All or nothing.
 */
final class InvoicePrices
{
    public function __construct(
        private readonly PurchaseOrders $orders,
        private readonly PurchasePrices $articles,
        private readonly CostLayers $layers,
        private readonly FreightInvoices $freight,
    ) {}

    /**
     * @param  list<array{line_id: string, unit_cost_cents: int}>  $entries
     * @return int the number of lines whose price changed
     */
    public function apply(PurchaseOrder $order, array $entries, string $documentNumber, ?string $actorId): int
    {
        return DB::transaction(function () use ($order, $entries, $documentNumber, $actorId): int {
            $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
            if (! in_array($order->status, [PurchaseOrder::RECEIVED, PurchaseOrder::PARTLY_RECEIVED], true)) {
                throw new PurchasingConflict('not_received', 'Alleen een ontvangen order is bij te werken met een factuur.');
            }
            $lines = PurchaseOrderLine::query()->where('order_id', $order->id)->get()->keyBy('id');
            $checked = [];
            foreach ($entries as $entry) {
                $line = $lines->get($entry['line_id']);
                if (! $line instanceof PurchaseOrderLine) {
                    throw new PurchasingConflict('unknown_line', 'Een regel hoort niet bij deze order.');
                }
                $checked[$line->id] = ['line' => $line, 'cents' => $entry['unit_cost_cents']];
            }

            $source = 'inkoop:'.$order->number;
            $layerIds = $this->freight->layerIdsForSource($source);
            $layerArticles = $layerIds === [] ? [] : DB::table('stock_layers')->where('tenant_id', $order->tenant_id)
                ->whereIn('id', $layerIds)->pluck('article_id', 'id')->all();
            $articleIds = array_values(array_unique(array_map(fn (array $entry): string => $entry['line']->article_id, $checked)));
            $backups = $this->orders->backups($order->supplier_id, $articleIds);
            // Lock the articles first, so a receipt of a newer order cannot slip in between the "newest receipt" check
            // and writing the article price.
            Article::query()->whereIn('id', $articleIds)->orderBy('id')->lockForUpdate()->pluck('id');
            $linesPerArticle = $lines->countBy('article_id')->all();
            $layerRows = $layerIds === [] ? [] : array_values(StockLayer::query()->whereIn('id', $layerIds)
                ->orderBy('received_at')->orderBy('id')->get(['id', 'article_id', 'unit_cost_cents', 'quantity'])->all());
            $claimed = [];
            $changed = 0;
            foreach ($checked as $entry) {
                $line = $entry['line'];
                $oldCents = $line->unit_cost_cents;
                if ($oldCents === $entry['cents']) {
                    continue;
                }
                $changed++;
                $line->unit_cost_cents = $entry['cents'];
                $line->save();
                $shared = ($linesPerArticle[$line->article_id] ?? 0) > 1;
                $targets = [];
                foreach ($layerArticles as $layerId => $articleId) {
                    if ($articleId === $line->article_id) {
                        $targets[] = (string) $layerId;
                    }
                }
                if ($shared) {
                    $targets = $this->layersOfLine($layerRows, $claimed, $line, $oldCents);
                }
                $newest = false;
                foreach ($targets as $layerId) {
                    $claimed[$layerId] = true;
                    $newest = ($this->layers->reviseUnitCost($layerId, $entry['cents']) === true) || $newest;
                }
                if ($newest && ! isset($backups[$line->article_id])) {
                    $this->articles->recordCostPrice($line->article_id, $entry['cents'], $actorId, $source);
                }
            }
            if ($documentNumber !== '' && $order->supplier_reference === '') {
                $order->supplier_reference = $documentNumber;
            }
            $order->touch();

            return $changed;
        });
    }

    /**
     * With more lines of one article on the order (packs, TAK-0030) a layer does not know its line: the layers of this
     * line are the unclaimed layers of the article booked at its old price, preferably one with exactly its received
     * quantity, otherwise the oldest ones until its received quantity is covered.
     *
     * @param  list<StockLayer>  $layerRows  only layers of this order
     * @param  array<string, true>  $claimed  layers an earlier line already took
     * @return list<string>
     */
    private function layersOfLine(array $layerRows, array $claimed, PurchaseOrderLine $line, ?int $oldCents): array
    {
        $received = $line->receivedUnits();
        $free = [];
        foreach ($layerRows as $layer) {
            if (isset($claimed[$layer->id]) || $layer->article_id !== $line->article_id || $layer->unit_cost_cents !== $oldCents) {
                continue;
            }
            if (Quantity::toUnits($layer->quantity) === $received) {
                return [$layer->id];
            }
            $free[] = $layer;
        }
        $taken = [];
        $covered = 0;
        foreach ($free as $layer) {
            if ($covered >= $received) {
                break;
            }
            $taken[] = $layer->id;
            $covered += Quantity::toUnits($layer->quantity);
        }

        return $taken;
    }
}
