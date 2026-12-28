<?php

namespace App\Domains\WorkOrders;

use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockMovement;
use App\Domains\Stock\StockReservation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which goods are with a job but still in the books, for the stock count (Melding: TAK-0520). Material leaves the stock only
 * when the nacalculatie is final (ADR 0170), so until then the shelf holds less than the stock says.
 */
final class WorkOrderGoods
{
    private const int PER_HUNDREDTH = Quantity::SCALE / 100;

    public function __construct(private readonly WorkOrderStock $stock, private readonly OrderSource $orders) {}

    /**
     * The given articles on every work order that still holds them (it reserves them until the nacalculatie is final), or
     * that booked them off, or registered them (also as returned), after `$since`. What was returned in full is no longer reserved.
     *
     * @param  list<string>  $articleIds
     * @return list<JobGoods>
     */
    public function of(array $articleIds, CarbonImmutable $since): array
    {
        if ($articleIds === []) {
            return [];
        }
        $workOrders = array_values(WorkOrder::live()->select(['id', 'number', 'status', 'data', 'completed_at', 'web_order_id', 'quote_id'])
            ->where(static fn (Builder $query): Builder => $query
                ->whereIn('id', StockReservation::query()->select('work_order_id')->whereNotNull('work_order_id')->whereIn('article_id', $articleIds))
                ->orWhereIn('id', StockMovement::query()->select('work_order_id')->whereNotNull('work_order_id')->whereIn('article_id', $articleIds)->where('created_at', '>', $since))
                ->orWhereIn('id', WorkOrderMaterial::query()->select('work_order_id')->whereIn('article_id', $articleIds)->where('created_at', '>', $since))
                ->orWhereIn('id', WorkOrderExtra::query()->select('work_order_id')->whereIn('article_id', $articleIds)->where('created_at', '>', $since)))
            ->orderBy('number')->get()->all());
        if ($workOrders === []) {
            return [];
        }
        $ids = array_map(static fn (WorkOrder $workOrder): string => $workOrder->id, $workOrders);
        $registered = $extras = $booked = $settled = [];
        foreach (WorkOrderMaterial::query()->select(['work_order_id', 'article_id', 'quantity_hundredths', 'used_on', 'created_at'])->whereIn('work_order_id', $ids)->whereIn('article_id', $articleIds)->get() as $line) {
            $registered[$line->work_order_id][(string) $line->article_id][] = ['quantity' => $line->quantity_hundredths * self::PER_HUNDREDTH, 'at' => $line->created_at ?? $since, 'used_on' => $line->used_on->toDateString()];
        }
        foreach (WorkOrderExtra::query()->select(['work_order_id', 'article_id', 'quantity_hundredths', 'created_at'])->where('kind', WorkOrderExtra::ARTICLE)->whereIn('work_order_id', $ids)->whereIn('article_id', $articleIds)->get() as $extra) {
            $extras[$extra->work_order_id][(string) $extra->article_id][] = ['quantity' => $extra->quantity_hundredths * self::PER_HUNDREDTH, 'at' => $extra->created_at ?? $since];
        }
        foreach (StockMovement::query()->select(['work_order_id', 'article_id', 'quantity', 'source', 'created_at'])->whereIn('work_order_id', $ids)->orderBy('created_at')->get() as $movement) {
            $id = (string) $movement->work_order_id;
            $booked[$id][$movement->article_id][] = ['quantity' => -Quantity::parse($movement->quantity), 'at' => $movement->created_at];
            if (str_starts_with($movement->source, WorkOrderStock::SETTLED)) {
                $settled[$id] ??= $movement->created_at;
            }
        }
        $delivered = $this->orders->delivered($workOrders);
        $plans = $this->stock->plannedOf(array_values(array_filter($workOrders, static fn (WorkOrder $workOrder): bool => $workOrder->status === WorkOrder::DONE)));
        $goods = [];
        foreach ($workOrders as $workOrder) {
            $id = $workOrder->id;
            $planned = array_intersect_key($plans[$id] ?? [], array_flip($articleIds));
            foreach (array_keys(($registered[$id] ?? []) + ($extras[$id] ?? []) + $planned) as $articleId) {
                $goods[] = new JobGoods(
                    $id, $workOrder->number, $articleId, $registered[$id][$articleId] ?? [], $extras[$id][$articleId] ?? [], $booked[$id][$articleId] ?? [],
                    $planned[$articleId] ?? 0, ($delivered[$id][$articleId] ?? 0) * self::PER_HUNDREDTH, $workOrder->completed_at, $settled[$id] ?? null,
                );
            }
        }

        return $goods;
    }

    /**
     * Which of these work orders were cancelled or deleted.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    public function gone(array $ids): array
    {
        return $ids === [] ? [] : array_values(array_diff($ids, WorkOrder::live()->whereIn('id', $ids)->get(['id'])->map(static fn (WorkOrder $workOrder): string => $workOrder->id)->all()));
    }
}
