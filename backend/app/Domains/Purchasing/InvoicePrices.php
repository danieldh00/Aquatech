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
            $shared = array_values($lines->filter(fn (PurchaseOrderLine $line): bool => ($linesPerArticle[$line->article_id] ?? 0) > 1)->all());
            $layersOfLines = $this->assignLayers($shared, $layerRows);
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
                $targets = [];
                foreach ($layerArticles as $layerId => $articleId) {
                    if ($articleId === $line->article_id) {
                        $targets[] = (string) $layerId;
                    }
                }
                if (($linesPerArticle[$line->article_id] ?? 0) > 1) {
                    if (array_key_exists($line->id, $layersOfLines) && $layersOfLines[$line->id] === null) {
                        throw new PurchasingConflict('layers_unclear', "De ontvangsten van {$line->code} zijn niet eenduidig aan de orderregels toe te wijzen: meer verpakkingen van dit artikel staan tegen dezelfde prijs en zijn in delen of in gelijke aantallen ontvangen. Zet de prijzen van de andere regels door en laat deze regels ongewijzigd.");
                    }
                    $targets = $layersOfLines[$line->id] ?? [];
                }
                $newest = false;
                foreach ($targets as $layerId) {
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
     * With more lines of one article on the order (packs, TAK-0030) a layer does not know its line, so the layers are
     * divided over the lines before any price changes, by the price they were booked at. A line whose price no other
     * line of the article shares owns all layers at that price. Lines sharing a price are only told apart when every
     * one of them was received in one go with a quantity no other has (one layer each); otherwise they cannot be told
     * apart and get null, so a price change on them is refused instead of guessed.
     *
     * @param  list<PurchaseOrderLine>  $lines  the lines of articles that are on the order more than once
     * @param  list<StockLayer>  $layerRows  only layers of this order
     * @return array<string, list<string>|null> layer ids per line id; null = cannot be told apart from another line
     */
    private function assignLayers(array $lines, array $layerRows): array
    {
        $groups = [];
        foreach ($lines as $line) {
            $groups[$line->article_id.'|'.($line->unit_cost_cents ?? '')][] = $line;
        }
        $assigned = [];
        foreach ($groups as $group) {
            $first = $group[0];
            $layers = array_values(array_filter($layerRows, fn (StockLayer $layer): bool => $layer->article_id === $first->article_id
                && $layer->unit_cost_cents === $first->unit_cost_cents));
            if (count($group) === 1) {
                $assigned[$first->id] = array_map(fn (StockLayer $layer): string => $layer->id, $layers);

                continue;
            }
            $received = array_filter($group, fn (PurchaseOrderLine $line): bool => $line->receivedUnits() > 0);
            $byQuantity = [];
            foreach ($received as $line) {
                $byQuantity[$line->receivedUnits()][] = $line;
            }
            $clear = count($layers) === count($received) && count($byQuantity) === count($received);
            $owned = [];
            foreach ($layers as $layer) {
                $owner = $byQuantity[Quantity::toUnits($layer->quantity)][0] ?? null;
                if ($owner === null || isset($owned[$owner->id])) {
                    $clear = false;
                    break;
                }
                $owned[$owner->id] = [$layer->id];
            }
            foreach ($group as $line) {
                $assigned[$line->id] = $clear ? ($owned[$line->id] ?? []) : null;
            }
        }

        return $assigned;
    }
}
