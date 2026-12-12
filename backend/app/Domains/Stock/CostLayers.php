<?php

namespace App\Domains\Stock;

use Carbon\CarbonImmutable;

/**
 * FIFO cost price of stock (ADR 0030, as in the old application). Every increase is a layer with its price per unit;
 * every decrease takes from the oldest layers first and records which layer and price it used. An unknown price stays
 * empty, never guessed; a shortage (stock below zero) is costed at the current purchase price of the article.
 * Runs inside the booking transaction of StockLedger.
 */
final class CostLayers
{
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
            $layer = StockLayer::query()->create([
                'article_id' => $articleId,
                'movement_id' => $movementId,
                'received_at' => $at,
                'quantity' => Quantity::forDatabase($delta),
                'remaining' => Quantity::forDatabase($remaining),
                'unit_cost_cents' => $cost,
                'source' => in_array($kind, [StockMovement::RECEIPT, StockMovement::COUNT, StockMovement::RETURN, StockMovement::CORRECTION], true) ? $kind : StockMovement::RECEIPT,
                'created_at' => $at,
            ]);
            $this->entry($movementId, $articleId, $layer->id, $delta, $cost, $at);

            return;
        }
        if ($delta < 0) {
            $shortage = $this->take($articleId, -$delta, function (StockLayer $layer, int $taken) use ($movementId, $articleId, $at): void {
                $this->entry($movementId, $articleId, $layer->id, -$taken, $layer->unit_cost_cents, $at);
            });
            if ($shortage > 0) {
                $this->entry($movementId, $articleId, null, -$shortage, $currentCostCents, $at);
            }
        }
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
     * @param  list<string>|null  $articleIds  null = all
     * @return array<string, array{value_cents: int, unknown: int}>
     */
    public function valueByArticle(?array $articleIds = null): array
    {
        $query = StockLayer::query()->where('remaining', '>', 0)
            ->select('article_id')
            ->selectRaw('coalesce(sum(case when unit_cost_cents is null then 0 else remaining * unit_cost_cents end), 0) as value')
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
            ->selectRaw('coalesce(sum(case when unit_cost_cents is null then 0 else remaining * unit_cost_cents end), 0) as value')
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
            ->selectRaw('sum(remaining * unit_cost_cents) / sum(remaining) as average')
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
        $inLayers = is_numeric($sum) ? Quantity::parse((string) $sum) : 0;
        $difference = max(0, $onHandBefore) - $inLayers;
        if ($difference > 0) {
            StockLayer::query()->create([
                'article_id' => $articleId,
                'movement_id' => null,
                'received_at' => $at,
                'quantity' => Quantity::forDatabase($difference),
                'remaining' => Quantity::forDatabase($difference),
                'unit_cost_cents' => $currentCostCents,
                'source' => 'beginstand',
                'created_at' => $at,
            ]);
        } elseif ($difference < 0) {
            $this->take($articleId, -$difference, static function (): void {});
        }
    }

    /**
     * Takes a quantity from the layers, oldest first; returns what was not in the layers (shortage).
     *
     * @param  callable(StockLayer, int): void  $onTake
     */
    private function take(string $articleId, int $quantity, callable $onTake): int
    {
        $rest = $quantity;
        $layers = StockLayer::query()->select(['id', 'remaining', 'unit_cost_cents'])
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
            $onTake($layer, $taken);
            $rest -= $taken;
        }

        return max(0, $rest);
    }

    private function entry(string $movementId, string $articleId, ?string $layerId, int $quantity, ?int $unitCostCents, CarbonImmutable $at): void
    {
        StockCostEntry::query()->create([
            'movement_id' => $movementId,
            'article_id' => $articleId,
            'layer_id' => $layerId,
            'quantity' => Quantity::forDatabase($quantity),
            'unit_cost_cents' => $unitCostCents,
            'created_at' => $at,
        ]);
    }
}
