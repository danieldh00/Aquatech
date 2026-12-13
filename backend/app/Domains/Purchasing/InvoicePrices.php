<?php

namespace App\Domains\Purchasing;

use App\Domains\Articles\PurchasePrices;
use App\Domains\Stock\CostLayers;
use App\Domains\Stock\Freight\FreightInvoices;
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
     * @return int the number of lines updated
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
            $backups = $this->orders->backups($order->supplier_id, array_values(array_unique(array_map(fn (array $entry): string => $entry['line']->article_id, $checked))));
            foreach ($checked as $entry) {
                $line = $entry['line'];
                $line->unit_cost_cents = $entry['cents'];
                $line->save();
                $newest = false;
                foreach ($layerArticles as $layerId => $articleId) {
                    if ($articleId === $line->article_id) {
                        $newest = ($this->layers->reviseUnitCost((string) $layerId, $entry['cents']) === true) || $newest;
                    }
                }
                if ($newest && ! isset($backups[$line->article_id])) {
                    $this->articles->recordCostPrice($line->article_id, $entry['cents'], $actorId, $source);
                }
            }
            if ($documentNumber !== '' && $order->supplier_reference === '') {
                $order->supplier_reference = $documentNumber;
            }
            $order->touch();

            return count($checked);
        });
    }
}
