<?php

namespace App\Domains\Stock;

use App\Domains\Articles\ArticleDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * FIFO cost price of stock (ADR 0030, as in the old application). Every increase is a layer with its price per unit;
 * every decrease takes from the oldest layers first and records which layer and price it used. An unknown price stays
 * empty, never guessed; a shortage (stock below zero) is costed at the current purchase price of the article.
 * Runs inside the booking transaction of StockLedger.
 *
 * Freight (ADR 0120): a layer can carry freight for its whole received quantity (`freight_cents`). The cost of a layer
 * is the purchase price plus its share of that freight, in the value of the stock and in what an issue costs. A new
 * receipt gets an estimate from the last layer of the article with freight; setFreight() is the only way to change it.
 */
final class CostLayers
{
    public const string ESTIMATED = 'geschat';

    public const string MANUAL = 'handmatig';

    public const string INVOICE = 'factuur';

    /** Source of a layer made from the opening stock; its price may still be filled in or corrected. */
    public const string OPENING = 'beginstand';

    /** Value of what is left of a layer in cents: purchase price plus the same share of its freight. */
    private const string LAYER_VALUE = 'remaining * unit_cost_cents + coalesce(freight_cents, 0) * remaining / quantity';

    public function __construct(private readonly ArticleDirectory $articles) {}

    /**
     * Processes one movement in the layers.
     *
     * @param  int  $delta  change in ten-thousandths
     * @param  int  $onHandBefore  stock before the movement in ten-thousandths
     * @param  int|null|false  $unitCostCents  price of an increase; false = not given (falls back on the current price)
     */
    public function record(string $articleId, ?int $currentCostCents, string $movementId, string $kind, int $delta, int $onHandBefore, int|null|false $unitCostCents, CarbonImmutable $at): void
    {
        $this->align($articleId, $currentCostCents, $onHandBefore, $at);
        if ($delta > 0) {
            $cost = $unitCostCents === false ? $currentCostCents : $unitCostCents;
            // With negative stock a receipt first fills the shortage; only the rest goes into the layer.
            $remaining = max(0, $delta - max(0, -$onHandBefore));
            // Without a freight invoice (yet) a receipt gets the freight per unit of the previous delivery, marked as an estimate.
            $estimate = $kind === StockMovement::RECEIPT ? $this->estimateFreight($articleId, $delta) : null;
            $layer = StockLayer::query()->create([
                'article_id' => $articleId,
                'movement_id' => $movementId,
                'received_at' => $at,
                'quantity' => Quantity::forDatabase($delta),
                'remaining' => Quantity::forDatabase($remaining),
                'unit_cost_cents' => $cost,
                'source' => in_array($kind, [StockMovement::RECEIPT, StockMovement::COUNT, StockMovement::RETURN, StockMovement::CORRECTION, StockMovement::ASSEMBLY], true) ? $kind : StockMovement::RECEIPT,
                'freight_cents' => $estimate,
                'freight_source' => $estimate === null ? '' : self::ESTIMATED,
                'created_at' => $at,
            ]);
            $this->entry($movementId, $articleId, $layer->id, $delta, $cost, $at, $estimate);

            return;
        }
        if ($delta < 0) {
            $shortage = $this->take($articleId, -$delta, function (StockLayer $layer, int $taken, ?int $freight) use ($movementId, $articleId, $at): void {
                $this->entry($movementId, $articleId, $layer->id, -$taken, $layer->unit_cost_cents, $at, $freight === null ? null : -$freight);
            });
            if ($shortage > 0) {
                $this->entry($movementId, $articleId, null, -$shortage, $currentCostCents, $at);
            }
        }
    }

    /**
     * What a movement took from the stock is worth: the price of the used layers with their freight, in cents. Null when
     * a part of it has no known price.
     */
    public function valueTaken(string $movementId): ?int
    {
        $value = 0.0;
        foreach (StockCostEntry::query()->select(['quantity', 'unit_cost_cents', 'freight_cents'])->where('movement_id', $movementId)->get() as $entry) {
            if ($entry->unit_cost_cents === null) {
                return null;
            }
            $value += -Quantity::parse($entry->quantity) * $entry->unit_cost_cents / Quantity::SCALE - ($entry->freight_cents ?? 0);
        }

        return max(0, (int) round($value));
    }

    /**
     * Replaces the open layers of an article by the layers of a count (Excel count with several lines). The old layers
     * stay as history with nothing remaining. Call after booking the count movement.
     *
     * @param  list<array{quantity: int, unit_cost_cents: int|null, received_at: CarbonImmutable}>  $layers  oldest first
     */
    public function replace(string $articleId, string $movementId, array $layers): void
    {
        StockLayer::query()->where('article_id', $articleId)->where('remaining', '>', 0)->update(['remaining' => 0]);
        $now = CarbonImmutable::now();
        foreach ($layers as $index => $layer) {
            if ($layer['quantity'] <= 0) {
                continue;
            }
            StockLayer::query()->create([
                'article_id' => $articleId,
                'movement_id' => $movementId,
                'received_at' => $layer['received_at'],
                'quantity' => Quantity::forDatabase($layer['quantity']),
                'remaining' => Quantity::forDatabase($layer['quantity']),
                'unit_cost_cents' => $layer['unit_cost_cents'],
                'source' => StockMovement::COUNT,
                // Distinct creation times keep the order of the file for layers on the same date.
                'created_at' => $now->addMicroseconds($index),
            ]);
        }
    }

    /**
     * The value of the remaining stock per article at the price of its layers (cents) and the quantity without a price.
     *
     * @param  list<string>|Builder<covariant Model>|null  $articleIds  ids or a subquery of them; null = all
     * @return array<string, array{value_cents: int, unknown: int}>
     */
    public function valueByArticle(array|Builder|null $articleIds = null): array
    {
        $query = StockLayer::query()->where('remaining', '>', 0)
            ->select('article_id')
            ->selectRaw('coalesce(sum(case when unit_cost_cents is null then 0 else '.self::LAYER_VALUE.' end), 0) as value')
            ->selectRaw('coalesce(sum(case when unit_cost_cents is null then remaining else 0 end), 0) as unknown')
            ->groupBy('article_id');
        if ($articleIds !== null) {
            if ($articleIds === []) {
                return [];
            }
            $query->whereIn('article_id', $articleIds);
        }
        $values = [];
        foreach ($query->toBase()->get() as $row) {
            /** @var object{article_id: string, value: string|int|float, unknown: string|int|float} $row */
            $values[$row->article_id] = ['value_cents' => (int) round((float) $row->value), 'unknown' => Quantity::parse((string) $row->unknown)];
        }

        return $values;
    }

    /**
     * The total value of the stock at the price of the layers (cents), the quantity and the number of articles without a price.
     *
     * @return array{value_cents: int, unknown_quantity: string, unknown_articles: int}
     */
    public function totalValue(): array
    {
        $row = StockLayer::query()->where('remaining', '>', 0)
            ->selectRaw('coalesce(sum(case when unit_cost_cents is null then 0 else '.self::LAYER_VALUE.' end), 0) as value')
            ->selectRaw('coalesce(sum(case when unit_cost_cents is null then remaining else 0 end), 0) as unknown')
            ->selectRaw('count(distinct case when unit_cost_cents is null then article_id end) as unknown_articles')
            ->toBase()->first();
        /** @var object{value: string|int|float, unknown: string|int|float, unknown_articles: string|int}|null $row */
        if ($row === null) {
            return ['value_cents' => 0, 'unknown_quantity' => '0', 'unknown_articles' => 0];
        }

        return [
            'value_cents' => (int) round((float) $row->value),
            'unknown_quantity' => Quantity::format(Quantity::parse((string) $row->unknown)),
            'unknown_articles' => (int) $row->unknown_articles,
        ];
    }

    /**
     * Weighted average price per unit of the remaining layers with a price, per article (for freezing a count).
     *
     * @param  list<string>  $articleIds
     * @return array<string, int>
     */
    public function averages(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $averages = [];
        $rows = StockLayer::query()
            ->whereIn('article_id', $articleIds)
            ->where('remaining', '>', 0)
            ->whereNotNull('unit_cost_cents')
            ->groupBy('article_id')
            ->select('article_id')
            ->selectRaw('sum('.self::LAYER_VALUE.') / sum(remaining) as average')
            ->toBase()
            ->get();
        foreach ($rows as $row) {
            /** @var object{article_id: string, average: string|int|float} $row */
            $averages[$row->article_id] = (int) round((float) $row->average);
        }

        return $averages;
    }

    /**
     * Makes the layers match the stock before a movement: what is missing comes in as a starting layer at the current
     * price (empty = unknown), what is too much goes off the oldest layers.
     */
    private function align(string $articleId, ?int $currentCostCents, int $onHandBefore, CarbonImmutable $at): void
    {
        $sum = StockLayer::query()->where('article_id', $articleId)->where('remaining', '>', 0)->toBase()->sum('remaining');
        $inLayers = Quantity::parse((string) $sum);
        $difference = max(0, $onHandBefore) - $inLayers;
        if ($difference > 0) {
            StockLayer::query()->create([
                'article_id' => $articleId,
                'movement_id' => null,
                'received_at' => $at,
                'quantity' => Quantity::forDatabase($difference),
                'remaining' => Quantity::forDatabase($difference),
                'unit_cost_cents' => $currentCostCents,
                'source' => self::OPENING,
                'created_at' => $at,
            ]);
        } elseif ($difference < 0) {
            $this->take($articleId, -$difference, static function (): void {});
        }
    }

    /**
     * Takes a quantity from the layers, oldest first; returns what was not in the layers (shortage).
     *
     * @param  callable(StockLayer, int, int|null): void  $onTake  layer, quantity taken and the freight that went with it
     */
    private function take(string $articleId, int $quantity, callable $onTake): int
    {
        $rest = $quantity;
        $layers = StockLayer::query()->select(['id', 'quantity', 'remaining', 'unit_cost_cents', 'freight_cents'])
            ->where('article_id', $articleId)->where('remaining', '>', 0)
            ->orderBy('received_at')->orderBy('created_at')->orderBy('id')
            ->lockForUpdate()->get();
        foreach ($layers as $layer) {
            if ($rest <= 0) {
                break;
            }
            $remaining = Quantity::parse($layer->remaining);
            $taken = min($rest, $remaining);
            StockLayer::query()->whereKey($layer->id)->update(['remaining' => Quantity::forDatabase($remaining - $taken)]);
            $freight = $layer->freight_cents === null ? null
                : self::freightShare($layer->freight_cents, Quantity::parse($layer->quantity), $remaining) - self::freightShare($layer->freight_cents, Quantity::parse($layer->quantity), $remaining - $taken);
            $onTake($layer, $taken, $freight);
            $rest -= $taken;
        }

        return max(0, $rest);
    }

    private function entry(string $movementId, string $articleId, ?string $layerId, int $quantity, ?int $unitCostCents, CarbonImmutable $at, ?int $freightCents = null): void
    {
        StockCostEntry::query()->create([
            'movement_id' => $movementId,
            'article_id' => $articleId,
            'layer_id' => $layerId,
            'quantity' => Quantity::forDatabase($quantity),
            'unit_cost_cents' => $unitCostCents,
            'freight_cents' => $freightCents,
            'created_at' => $at,
        ]);
    }

    /**
     * Sets the freight of a layer (cents over the whole received quantity, excluding VAT) with its source. What was
     * already issued from the layer keeps its cost; only what is left counts with the new freight from now on. The
     * only place where the freight of a layer changes (ADR 0120). Runs inside the caller's transaction.
     *
     * @return string|null the article of the layer, or null when the layer does not exist here
     */
    public function setFreight(string $layerId, int $freightCents, string $source): ?string
    {
        $layer = StockLayer::query()->select(['id', 'article_id'])->whereKey($layerId)->lockForUpdate()->first();
        if ($layer === null) {
            return null;
        }
        StockLayer::query()->whereKey($layer->id)->update([
            'freight_cents' => max(0, $freightCents),
            'freight_source' => in_array($source, [self::MANUAL, self::INVOICE, self::ESTIMATED], true) ? $source : self::MANUAL,
        ]);
        $this->syncTransportCost($layer->article_id);

        return $layer->article_id;
    }

    /**
     * Sets the purchase price per unit of a received layer to the price of the invoice (Melding: TAK-0021). What was
     * already issued from the layer keeps its cost; only what is left is valued at the new price. Runs inside the
     * caller's transaction.
     *
     * @return bool|null whether the layer is the newest receipt of its article; null when it is no receipt layer here
     */
    public function reviseUnitCost(string $layerId, int $unitCostCents): ?bool
    {
        $layer = StockLayer::query()->select(['id', 'article_id', 'received_at'])->whereKey($layerId)
            ->where('source', StockMovement::RECEIPT)->lockForUpdate()->first();
        if ($layer === null) {
            return null;
        }
        StockLayer::query()->whereKey($layer->id)->update(['unit_cost_cents' => max(0, $unitCostCents)]);

        return ! StockLayer::query()->where('article_id', $layer->article_id)->where('source', StockMovement::RECEIPT)
            ->where('received_at', '>', $layer->received_at)->exists();
    }

    /**
     * Fills in the purchase price of a layer whose price was unknown (or of the opening stock), and gives every cost
     * line that took from this layer the same price, so margin reports and stock value follow (Melding: TAK-0058, as
     * the old `setLayerCost`). A price that came with a receipt stays fixed: that one changes only through a supplier
     * invoice (`reviseUnitCost`). Runs inside the caller's transaction.
     *
     * @return string|null the article of the layer; null when the layer does not exist for this article
     *
     * @throws LayerPriceFixed when the layer already has a price from a receipt
     */
    public function setUnknownCost(string $articleId, string $layerId, int $unitCostCents): ?string
    {
        $layer = StockLayer::query()->select(['id', 'article_id', 'unit_cost_cents', 'source'])->whereKey($layerId)->where('article_id', $articleId)->lockForUpdate()->first();
        if ($layer === null) {
            return null;
        }
        if ($layer->unit_cost_cents !== null && $layer->source !== self::OPENING) {
            throw new LayerPriceFixed;
        }
        StockLayer::query()->whereKey($layer->id)->update(['unit_cost_cents' => $unitCostCents]);
        StockCostEntry::query()->where('layer_id', $layer->id)->update(['unit_cost_cents' => $unitCostCents]);

        return $layer->article_id;
    }

    /**
     * The freight of what is still in a layer: the same share of the freight as of the quantity, rounded to cents.
     * Taking the difference of two shares makes the issues of a layer add up exactly to its freight.
     */
    public static function freightShare(int $freightCents, int $quantity, int $remaining): int
    {
        if ($quantity <= 0) {
            return 0;
        }

        return (int) round($freightCents * $remaining / $quantity);
    }

    /**
     * Sets "Transportkosten inkoop" of the article to the freight per unit of the latest delivery with freight
     * (Melding: TAK-0007, as in the old app). Nothing changes when the article never had freight.
     */
    private function syncTransportCost(string $articleId): void
    {
        $last = StockLayer::query()->select(['quantity', 'freight_cents'])->where('article_id', $articleId)->whereNotNull('freight_cents')
            ->orderByDesc('received_at')->orderByDesc('created_at')->orderByDesc('id')->first();
        if ($last === null || $last->freight_cents === null) {
            return;
        }
        $this->articles->setTransportCost($articleId, self::freightShare($last->freight_cents, Quantity::parse($last->quantity), Quantity::SCALE));
    }

    /**
     * The estimated freight of a new receipt: the freight per unit of the last layer of the article that has freight,
     * times the received quantity. Null when the article never had freight.
     */
    private function estimateFreight(string $articleId, int $quantity): ?int
    {
        $last = StockLayer::query()->select(['quantity', 'freight_cents'])->where('article_id', $articleId)->whereNotNull('freight_cents')
            ->orderByDesc('received_at')->orderByDesc('created_at')->orderByDesc('id')->first();
        if ($last === null || $last->freight_cents === null) {
            return null;
        }

        return self::freightShare($last->freight_cents, Quantity::parse($last->quantity), $quantity);
    }
}
