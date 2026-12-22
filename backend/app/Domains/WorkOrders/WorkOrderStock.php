<?php

namespace App\Domains\WorkOrders;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\Reservations;
use App\Domains\Stock\StockException;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockMovement;
use App\Models\User;

/**
 * What a work order does to the stock (ADR 0080, through the domain Stock, ADR 0030):
 * - an open work order reserves per article what it still needs: planned minus what is already booked as used;
 * - a booked material line takes its quantity from stock (source `verbruik:<line>`), a change books only the difference;
 * - Gereed books what is still reserved off, unless material was booked on the work order (then only the rest of the
 *   reservation lapses); Geannuleerd and deleting release the reservation.
 * - what Gereed booked off (source `gereed:<number>`) counts as booked: a later save of a Gereed work order books
 *   nothing again, and reopen + Gereed books only the difference (Melding: TAK-0185).
 * Every method runs inside the caller's transaction.
 */
final class WorkOrderStock
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly Reservations $reservations,
        private readonly ArticleDirectory $articles,
    ) {}

    /**
     * After every change of a work order: reserve, or on Gereed book off.
     *
     * @throws WorkOrderRefused
     */
    public function sync(WorkOrder $workOrder, ?User $actor): void
    {
        if ($workOrder->deleted_at !== null || $workOrder->status === WorkOrder::CANCELLED) {
            $this->reservations->release(Reservations::WORK_ORDER, $workOrder->id);

            return;
        }
        if ($workOrder->status === WorkOrder::DONE) {
            $this->complete($workOrder, $actor);

            return;
        }
        $this->reservations->replace(Reservations::WORK_ORDER, $workOrder->id, $this->stillNeeded($workOrder));
    }

    /**
     * Books a material line against the stock: the line now takes `quantity` (0 when it is removed) of its article.
     * A line without a known article (free text) takes nothing. What an earlier Gereed already took from stock for the
     * article counts as booked: lines only take what goes beyond it (Melding: TAK-0331).
     *
     * @throws WorkOrderRefused
     */
    public function bookUsage(WorkOrder $workOrder, WorkOrderMaterial $line, int $quantityHundredths, ?string $articleId, ?User $actor): void
    {
        $source = 'verbruik:'.$line->id;
        $wanted = $quantityHundredths * (Quantity::SCALE / 100);
        try {
            // Another article than before: return the old one first.
            if ($line->stock_article_id !== null && $line->stock_booked !== 0 && $line->stock_article_id !== $articleId) {
                $this->bookLine($workOrder, $line, $line->stock_article_id, 0, $source, $actor);
                $line->stock_booked = 0;
            }
            if ($articleId === null) {
                $line->stock_article_id = null;
                $line->stock_booked = 0;

                return;
            }
            $this->bookLine($workOrder, $line, $articleId, $wanted, $source, $actor);
            $line->stock_article_id = $articleId;
            $line->stock_booked = $wanted;
        } catch (StockException $error) {
            throw WorkOrderRefused::because('stock_refused', $error->getMessage());
        }
    }

    /**
     * Per article (ten-thousandths) what the work order still needs: planned minus booked usage and minus what an
     * earlier Gereed booked off, never below zero.
     *
     * @return array<string, int>
     */
    public function stillNeeded(WorkOrder $workOrder): array
    {
        $planned = $this->planned($workOrder);
        if ($planned === []) {
            return [];
        }
        foreach ($this->bookedOff($workOrder->id) as $articleId => $booked) {
            if (isset($planned[$articleId])) {
                $planned[$articleId] -= $booked;
            }
        }

        return array_filter($planned, static fn (int $quantity): bool => $quantity > 0);
    }

    /**
     * Per article (ten-thousandths) what the plan of the work order asks for. A line without article id is looked up on
     * its code (also an old number of the article); article groups and unknown codes reserve nothing.
     *
     * @return array<string, int>
     */
    public function planned(WorkOrder $workOrder): array
    {
        $materials = is_array($workOrder->data['materials'] ?? null) ? $workOrder->data['materials'] : [];
        $codes = [];
        $ids = [];
        foreach ($materials as $material) {
            if (! is_array($material)) {
                continue;
            }
            if (is_string($material['article_id'] ?? null) && $material['article_id'] !== '') {
                $ids[] = $material['article_id'];
            } elseif (is_string($material['code'] ?? null) && trim($material['code']) !== '') {
                $codes[] = trim($material['code']);
            }
        }
        $byId = $this->articles->byIds($ids);
        $byCode = $codes === [] ? [] : $this->articles->byCodes($codes);
        $planned = [];
        foreach ($materials as $material) {
            if (! is_array($material) || ! is_int($material['quantity_hundredths'] ?? null) || $material['quantity_hundredths'] <= 0) {
                continue;
            }
            $id = is_string($material['article_id'] ?? null) ? $material['article_id'] : '';
            $article = $id !== '' ? ($byId[$id] ?? null) : ($byCode[mb_strtoupper(trim(is_string($material['code'] ?? null) ? $material['code'] : ''))] ?? null);
            if ($article === null || $article['is_group'] || $article['archived']) {
                continue;
            }
            $planned[$article['id']] = ($planned[$article['id']] ?? 0) + $material['quantity_hundredths'] * (Quantity::SCALE / 100);
        }

        return $planned;
    }

    /**
     * The stock picture of a work order for its screen: per planned article what the plan asks for, what is booked
     * off, what this work order still reserves, and the stock of the warehouse.
     *
     * @return list<array{article_id: string, code: string, name: string, unit: string, planned: string, used: string, reserved: string, on_hand: string, free: string, booked_off: bool}>
     */
    public function panel(WorkOrder $workOrder): array
    {
        $planned = $this->planned($workOrder);
        if ($planned === []) {
            return [];
        }
        $ids = array_keys($planned);
        $articles = $this->articles->byIds($ids);
        $levels = $this->ledger->levels($ids);
        $reservedAll = $this->ledger->reserved($ids);
        $reservedHere = $this->reservations->totalsFor(Reservations::WORK_ORDER, $workOrder->id);
        $used = $this->bookedOff($workOrder->id);
        $rows = [];
        foreach ($planned as $articleId => $quantity) {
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
        $materials = is_array($workOrder->data['materials'] ?? null) ? $workOrder->data['materials'] : [];
        $ids = [];
        $codes = [];
        foreach ($materials as $material) {
            if (! is_array($material)) {
                continue;
            }
            if (is_string($material['article_id'] ?? null) && $material['article_id'] !== '') {
                $ids[] = $material['article_id'];
            } elseif (is_string($material['code'] ?? null) && trim($material['code']) !== '') {
                $codes[] = trim($material['code']);
            }
        }
        $byId = $this->articles->byIds($ids);
        $byCode = $codes === [] ? [] : $this->articles->byCodes($codes);
        $result = ['not_in_stock' => [], 'choose_sub_item' => []];
        foreach ($materials as $material) {
            if (! is_array($material) || ! is_int($material['quantity_hundredths'] ?? null) || $material['quantity_hundredths'] <= 0) {
                continue;
            }
            $id = is_string($material['article_id'] ?? null) ? $material['article_id'] : '';
            $code = is_string($material['code'] ?? null) ? trim($material['code']) : '';
            $article = $id !== '' ? ($byId[$id] ?? null) : ($byCode[mb_strtoupper($code)] ?? null);
            if ($article !== null && ! $article['is_group'] && ! $article['archived']) {
                continue;
            }
            $key = $article !== null && $article['is_group'] && ! $article['archived'] ? 'choose_sub_item' : 'not_in_stock';
            $result[$key][] = [
                'code' => $code !== '' ? $code : ($article['code'] ?? ''),
                'description' => is_string($material['description'] ?? null) ? $material['description'] : '',
                'quantity' => Quantity::format($material['quantity_hundredths'] * (Quantity::SCALE / 100)),
                'unit' => is_string($material['unit'] ?? null) ? $material['unit'] : '',
            ];
        }

        return $result;
    }

    /**
     * Gereed: what is still reserved is booked off, unless usage was booked; then only the reservation lapses.
     *
     * @throws WorkOrderRefused
     */
    private function complete(WorkOrder $workOrder, ?User $actor): void
    {
        if ($this->used($workOrder->id) === []) {
            try {
                foreach ($this->stillNeeded($workOrder) as $articleId => $quantity) {
                    $this->ledger->book($articleId, -$quantity, StockMovement::ISSUE, 'gereed:'.$workOrder->number, 'Werkorder gereed', $actor, false, $workOrder->id);
                }
            } catch (StockException $error) {
                throw WorkOrderRefused::because('stock_refused', $error->getMessage());
            }
        }
        $this->reservations->release(Reservations::WORK_ORDER, $workOrder->id);
    }

    /**
     * Per article (ten-thousandths) what is booked off for the work order: usage of its material lines plus the net
     * movements an earlier Gereed booked (a later return on the same source counts back).
     *
     * @return array<string, int>
     */
    private function bookedOff(string $workOrderId): array
    {
        $booked = $this->used($workOrderId);
        foreach ($this->issuedAtDone($workOrderId) as $articleId => $issued) {
            $booked[$articleId] = ($booked[$articleId] ?? 0) + $issued;
        }

        return $booked;
    }

    /**
     * Per article (ten-thousandths) what Gereed booked off for the work order, from the stock log (source
     * `gereed:<number>`, positive = taken from stock).
     *
     * @return array<string, int>
     */
    private function issuedAtDone(string $workOrderId): array
    {
        $issued = [];
        $rows = StockMovement::query()->where('work_order_id', $workOrderId)->where('source', 'like', 'gereed:%')
            ->groupBy('article_id')->selectRaw('article_id, sum(quantity) as moved')->get();
        foreach ($rows as $row) {
            $moved = $row->getAttribute('moved');
            $article = $row->getAttribute('article_id');
            if (is_string($article) && is_numeric($moved)) {
                $quantity = -Quantity::parse((string) $moved);
                if ($quantity !== 0) {
                    $issued[$article] = $quantity;
                }
            }
        }

        return $issued;
    }

    /**
     * Booked usage per article (ten-thousandths) of the material lines of a work order.
     *
     * @return array<string, int>
     */
    private function used(string $workOrderId): array
    {
        $used = [];
        $rows = WorkOrderMaterial::query()->where('work_order_id', $workOrderId)->whereNotNull('stock_article_id')
            ->groupBy('stock_article_id')->selectRaw('stock_article_id, sum(stock_booked) as booked')->get();
        foreach ($rows as $row) {
            $booked = $row->getAttribute('booked');
            $article = $row->getAttribute('stock_article_id');
            if (is_string($article) && is_numeric($booked) && (int) $booked !== 0) {
                $used[$article] = (int) $booked;
            }
        }

        return $used;
    }

    /**
     * Moves the stock for one line from what it booked so far to `$wanted` (ten-thousandths). The stock only moves for
     * the part of the usage of all lines on this article that is not covered by what Gereed booked off (source
     * `gereed:<number>`): material registered after Gereed does not take the same article a second time.
     *
     * @throws StockException
     */
    private function bookLine(WorkOrder $workOrder, WorkOrderMaterial $line, string $articleId, int $wanted, string $source, ?User $actor): void
    {
        $before = $line->stock_article_id === $articleId ? $line->stock_booked : 0;
        $others = (int) WorkOrderMaterial::query()->where('work_order_id', $workOrder->id)->where('stock_article_id', $articleId)
            ->whereKeyNot($line->id)->sum('stock_booked');
        $covered = $this->issuedAtDone($workOrder->id)[$articleId] ?? 0;
        $delta = max(0, $others + $wanted - $covered) - max(0, $others + $before - $covered);
        if ($delta !== 0) {
            $this->book($articleId, -$delta, $source, $workOrder, $actor);
        }
    }

    /**
     * @throws StockException
     */
    private function book(string $articleId, int $delta, string $source, WorkOrder $workOrder, ?User $actor): void
    {
        $this->ledger->book($articleId, $delta, $delta < 0 ? StockMovement::ISSUE : StockMovement::RETURN, $source, 'Materiaalverbruik '.$workOrder->number, $actor, false, $workOrder->id);
    }
}
