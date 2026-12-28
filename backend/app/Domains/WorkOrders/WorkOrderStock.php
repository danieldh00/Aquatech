<?php

namespace App\Domains\WorkOrders;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\Reservations;
use App\Domains\Stock\StockException;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a work order does to the stock (ADR 0170, through the domain Stock, ADR 0030):
 * - from the plan until the nacalculatie is final it reserves per article what it needs: the larger of planned and
 *   registered (planned minus the returns when only returns are registered), plus Meerwerk, minus what it already took from stock; registered material that a sales order next to it
 *   delivers (OrderSource::delivered) belongs to that order;
 * - registering material and Gereed move nothing;
 * - only settle(), called when the nacalculatie is made final, moves stock: the actual quantity minus everything this
 *   work order booked before, so a repeat moves nothing and a correction only the difference;
 * - cancelling, deleting and a final nacalculatie release the reservation.
 * What a work order booked before this rule (sources `verbruik:<line>` and `gereed:<number>`) counts as already taken.
 * Every method runs inside the caller's transaction.
 *
 * @phpstan-import-type ArticleBrief from \App\Domains\Articles\ArticleDirectory
 */
final class WorkOrderStock
{
    /** Source of the bookings of a final nacalculatie, followed by the number of the work order. */
    public const string SETTLED = 'nacalculatie:';

    private const int PER_HUNDREDTH = Quantity::SCALE / 100;

    public function __construct(
        private readonly StockLedger $ledger,
        private readonly Reservations $reservations,
        private readonly ArticleDirectory $articles,
        private readonly WorkOrderArticles $lookup,
        private readonly OrderSource $orders,
    ) {}

    /**
     * After every change of a work order, its material or its Meerwerk: the reservation follows.
     */
    public function sync(WorkOrder $workOrder): void
    {
        if ($workOrder->deleted_at !== null || $workOrder->status === WorkOrder::CANCELLED || WorkOrderCostingRecord::isFinal($workOrder->id)) {
            $this->release($workOrder);

            return;
        }
        $this->reservations->replace(Reservations::WORK_ORDER, $workOrder->id, $this->stillNeeded($workOrder));
    }

    /**
     * Frees everything the work order reserves.
     */
    public function release(WorkOrder $workOrder): void
    {
        $this->reservations->release(Reservations::WORK_ORDER, $workOrder->id);
    }

    /**
     * Makes the stock taken by this work order exactly `$actual`: books per article only the difference with what it
     * booked before. The caller holds the lock on the work order.
     *
     * An article in `$corrected` was put right by hand before: what comes back to stock leaves it again as a correction without
     * the work order, so the stock stays as it is and the work order has taken exactly what it used.
     *
     * @param  array<string, int>  $actual  article id => ten-thousandths
     * @param  list<string>  $corrected
     *
     * @throws WorkOrderRefused
     */
    public function settle(WorkOrder $workOrder, array $actual, ?User $actor, array $corrected = []): void
    {
        $ids = array_values(array_unique([...array_keys($actual), ...array_keys($this->bookedOff($workOrder->id))]));
        $this->ledger->lockArticles($ids);
        $booked = $this->bookedOff($workOrder->id);
        $articles = $this->articles->byIds($ids);
        sort($ids);
        foreach ($ids as $articleId) {
            $delta = ($actual[$articleId] ?? 0) - ($booked[$articleId] ?? 0);
            if ($delta === 0) {
                continue;
            }
            try {
                $this->ledger->book($articleId, -$delta, $delta > 0 ? StockMovement::ISSUE : StockMovement::RETURN, self::SETTLED.$workOrder->number, 'Nacalculatie '.$workOrder->number, $actor, false, $workOrder->id);
                if ($delta < 0 && in_array($articleId, $corrected, true)) {
                    $this->ledger->book($articleId, $delta, StockMovement::CORRECTION, self::SETTLED.$workOrder->number, 'Was al met de hand gecorrigeerd ('.$workOrder->number.')', $actor);
                }
            } catch (StockException $error) {
                throw WorkOrderRefused::because('stock_refused', trim(($articles[$articleId]['code'] ?? '').': '.$error->getMessage(), ': '));
            }
        }
    }

    /**
     * What making the nacalculatie final for the first time would put back in stock because registering or Gereed booked
     * more off before ADR 0170 (also double, TAK-0185). `corrected`: a correction upwards or a count was booked for the article since, so the stock was
     * probably put right by hand already.
     *
     * @param  array<string, int>  $actual  article id => ten-thousandths
     * @return array<string, array{quantity: int, corrected: bool}> per article, ten-thousandths
     */
    public function returns(WorkOrder $workOrder, array $actual): array
    {
        $returns = [];
        foreach ($this->bookedOff($workOrder->id) as $articleId => $booked) {
            $back = $booked - ($actual[$articleId] ?? 0);
            if ($back <= 0) {
                continue;
            }
            $last = StockMovement::query()->where('work_order_id', $workOrder->id)->where('article_id', $articleId)->max('created_at');
            $returns[$articleId] = ['quantity' => $back, 'corrected' => StockMovement::query()->where('article_id', $articleId)->whereNull('work_order_id')->where('created_at', '>=', $last)
                ->where(static fn (Builder $query): Builder => $query->where('kind', StockMovement::COUNT)->orWhere(static fn (Builder $either): Builder => $either->where('kind', StockMovement::CORRECTION)->where('quantity', '>', 0)))
                ->exists()];
        }

        return $returns;
    }

    /**
     * Per article (ten-thousandths) what the work order still needs, never below zero.
     *
     * @return array<string, int>
     */
    public function stillNeeded(WorkOrder $workOrder): array
    {
        $wanted = $this->planned($workOrder);
        $delivered = $this->orders->delivered([$workOrder])[$workOrder->id] ?? [];
        foreach ($this->registered($workOrder->id) as $articleId => $quantity) {
            $wanted[$articleId] = $quantity < 0
                // Only returns: what was planned is used, minus those.
                ? ($wanted[$articleId] ?? 0) + $quantity
                : max($wanted[$articleId] ?? 0, $quantity - ($delivered[$articleId] ?? 0) * self::PER_HUNDREDTH);
        }
        foreach (WorkOrderExtra::query()->where('work_order_id', $workOrder->id)->where('kind', WorkOrderExtra::ARTICLE)->whereNotNull('article_id')->get(['article_id', 'quantity_hundredths']) as $extra) {
            $wanted[(string) $extra->article_id] = ($wanted[(string) $extra->article_id] ?? 0) + $extra->quantity_hundredths * self::PER_HUNDREDTH;
        }
        foreach ($this->bookedOff($workOrder->id) as $articleId => $booked) {
            if (isset($wanted[$articleId])) {
                $wanted[$articleId] -= $booked;
            }
        }

        return array_filter($wanted, static fn (int $quantity): bool => $quantity > 0);
    }

    /**
     * Per article (ten-thousandths) what the plan of the work order asks for. A line without article id is looked up on
     * its code (also an old number of the article); article groups and unknown codes reserve nothing.
     *
     * @return array<string, int>
     */
    public function planned(WorkOrder $workOrder): array
    {
        return $this->plannedOf([$workOrder])[$workOrder->id] ?? [];
    }

    /**
     * planned() for several work orders at once, with their articles looked up in one go.
     *
     * @param  list<WorkOrder>  $workOrders
     * @return array<string, array<string, int>> work order id => article id => ten-thousandths
     */
    public function plannedOf(array $workOrders): array
    {
        $planned = [];
        foreach ($this->plannedLines($workOrders) as [$material, $article, $workOrderId]) {
            if ($article !== null && ! $article['is_group'] && ! $article['archived']) {
                $planned[$workOrderId][$article['id']] = ($planned[$workOrderId][$article['id']] ?? 0) + $material['quantity_hundredths'] * self::PER_HUNDREDTH;
            }
        }

        return $planned;
    }

    /**
     * The free stock per article (on hand minus every reservation), as text.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public function free(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $levels = $this->ledger->levels($ids);
        $reserved = $this->ledger->reserved($ids);
        $free = [];
        foreach ($ids as $id) {
            $free[$id] = Quantity::format(Quantity::parse($levels[$id]['on_hand'] ?? '0') - ($reserved[$id] ?? 0));
        }

        return $free;
    }

    /**
     * The stock picture of a work order for its screen: per planned article what the plan asks for, what is booked
     * off, what this work order still reserves, and the stock of the warehouse. Registered material and Meerwerk outside the plan are in it too.
     *
     * @return list<array{article_id: string, code: string, name: string, unit: string, planned: string, used: string, reserved: string, on_hand: string, free: string, booked_off: bool}>
     */
    public function panel(WorkOrder $workOrder): array
    {
        $planned = $this->planned($workOrder);
        $used = $this->bookedOff($workOrder->id);
        $reservedHere = $this->reservations->totalsFor(Reservations::WORK_ORDER, $workOrder->id);
        $ids = array_map(strval(...), array_keys($planned + $used + $reservedHere));
        if ($ids === []) {
            return [];
        }
        $articles = $this->articles->byIds($ids);
        $levels = $this->ledger->levels($ids);
        $reservedAll = $this->ledger->reserved($ids);
        $rows = [];
        foreach ($ids as $articleId) {
            $quantity = $planned[$articleId] ?? 0;
            $article = $articles[$articleId] ?? null;
            if ($article === null) {
                continue;
            }
            $onHand = Quantity::parse($levels[$articleId]['on_hand'] ?? '0');
            $usedHere = $used[$articleId] ?? 0;
            $rows[] = [
                'article_id' => $articleId, 'code' => $article['code'], 'name' => $article['name'], 'unit' => $article['unit'],
                'planned' => Quantity::format($quantity), 'used' => Quantity::format($usedHere),
                'reserved' => Quantity::format($reservedHere[$articleId] ?? 0), 'on_hand' => Quantity::format($onHand),
                'free' => Quantity::format($onHand - ($reservedAll[$articleId] ?? 0)),
                'booked_off' => $usedHere >= $quantity,
            ];
        }
        usort($rows, static fn (array $left, array $right): int => strcmp($left['code'], $right['code']));

        return $rows;
    }

    /**
     * The planned material lines that reserve nothing (Melding: TAK-0105): `not_in_stock` has no stock article (unknown
     * code, archived article or no code), `choose_sub_item` is an article group that needs a size choice first.
     *
     * @return array{not_in_stock: list<array{code: string, description: string, quantity: string, unit: string}>, choose_sub_item: list<array{code: string, description: string, quantity: string, unit: string}>}
     */
    public function unreserved(WorkOrder $workOrder): array
    {
        $result = ['not_in_stock' => [], 'choose_sub_item' => []];
        foreach ($this->plannedLines([$workOrder]) as [$material, $article]) {
            if ($article !== null && ! $article['is_group'] && ! $article['archived']) {
                continue;
            }
            $key = $article !== null && $article['is_group'] && ! $article['archived'] ? 'choose_sub_item' : 'not_in_stock';
            $result[$key][] = [
                'code' => $material['code'] !== '' ? $material['code'] : ($article['code'] ?? ''),
                'description' => $material['description'],
                'quantity' => Quantity::format($material['quantity_hundredths'] * self::PER_HUNDREDTH),
                'unit' => $material['unit'],
            ];
        }

        return $result;
    }

    /**
     * The planned material lines with a quantity, each with its article (or null) and its work order.
     *
     * @param  list<WorkOrder>  $workOrders
     * @return list<array{0: array{article_id: string|null, code: string, description: string, unit: string, quantity_hundredths: int}, 1: ArticleBrief|null, 2: string}>
     */
    private function plannedLines(array $workOrders): array
    {
        $lines = $owners = [];
        foreach ($workOrders as $workOrder) {
            foreach (is_array($workOrder->data['materials'] ?? null) ? $workOrder->data['materials'] : [] as $material) {
                if (is_array($material) && ($line = WorkOrderData::material($material))['quantity_hundredths'] > 0) {
                    $lines[] = ['article_id' => $line['article_id'], 'code' => $line['code'], 'description' => $line['description'], 'unit' => $line['unit'], 'quantity_hundredths' => $line['quantity_hundredths']];
                    $owners[] = $workOrder->id;
                }
            }
        }
        $articles = $this->lookup->of($lines);

        return array_map(static fn (int $index): array => [$lines[$index], $articles[$index], $owners[$index]], array_keys($lines));
    }

    /**
     * Per article (ten-thousandths) what the material lines of the work order register, returns subtracted.
     *
     * @return array<string, int>
     */
    private function registered(string $workOrderId): array
    {
        $registered = [];
        foreach (WorkOrderMaterial::query()->where('work_order_id', $workOrderId)->whereNotNull('article_id')
            ->groupBy('article_id')->selectRaw('article_id, sum(quantity_hundredths) as used')->get() as $row) {
            $article = $row->getAttribute('article_id');
            $used = $row->getAttribute('used');
            if (is_string($article) && is_numeric($used)) {
                $registered[$article] = (int) $used * self::PER_HUNDREDTH;
            }
        }

        return $registered;
    }

    /**
     * Per article (ten-thousandths) what this work order took from stock so far: every stock movement that carries the
     * work order, whatever booked it.
     *
     * @return array<string, int>
     */
    public function bookedOff(string $workOrderId): array
    {
        $booked = [];
        foreach (StockMovement::query()->where('work_order_id', $workOrderId)->groupBy('article_id')->selectRaw('article_id, sum(quantity) as moved')->get() as $row) {
            $article = $row->getAttribute('article_id');
            $moved = $row->getAttribute('moved');
            if (is_string($article) && is_numeric($moved) && ($quantity = -Quantity::parse((string) $moved)) !== 0) {
                $booked[$article] = $quantity;
            }
        }

        return $booked;
    }
}
