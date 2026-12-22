<?php

namespace App\Domains\WorkOrders;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockMovement;

/**
 * Work orders whose planned material Gereed booked off more than planned (Melding: TAK-0185): before the fix a later
 * save of a Gereed work order booked the plan off again. Read-only; Bewaking shows the list so the beheerder can book a
 * correction on the article. Nothing is corrected automatically.
 */
final class DoubleBookedStock
{
    public function __construct(
        private readonly WorkOrderStock $stock,
        private readonly ArticleDirectory $articles,
    ) {}

    /**
     * Per work order and article: planned, booked off at Gereed and the excess (ten-thousandths), excess above zero only,
     * ordered by work order number and article code.
     *
     * @return list<array{number: string, code: string, planned: int, issued: int, excess: int}>
     */
    public function list(): array
    {
        $rows = StockMovement::query()->whereNotNull('work_order_id')->where('source', 'like', 'gereed:%')
            // A final nacalculatie has set the stock right already (ADR 0170).
            ->whereNotIn('work_order_id', WorkOrderCostingRecord::query()->select('work_order_id')->where('status', WorkOrderCostingRecord::FINAL))
            ->groupBy('work_order_id', 'article_id')
            ->selectRaw('work_order_id, article_id, sum(quantity) as moved')
            ->havingRaw('count(*) > 1')->get();
        if ($rows->isEmpty()) {
            return [];
        }
        $workOrderIds = array_values(array_unique(array_filter($rows->pluck('work_order_id')->all(), is_string(...))));
        $workOrders = WorkOrder::query()->select(['id', 'number', 'data'])->whereIn('id', $workOrderIds)->get()->keyBy('id');
        $articleRows = $this->articles->byIds(array_values(array_unique(array_filter($rows->pluck('article_id')->all(), is_string(...)))));

        $result = [];
        $plans = [];
        foreach ($rows as $row) {
            $workOrderId = $row->getAttribute('work_order_id');
            $articleId = $row->getAttribute('article_id');
            $moved = $row->getAttribute('moved');
            $workOrder = is_string($workOrderId) ? $workOrders->get($workOrderId) : null;
            if (! $workOrder instanceof WorkOrder || ! is_string($articleId) || ! is_numeric($moved)) {
                continue;
            }
            $plans[$workOrder->id] ??= $this->stock->planned($workOrder);
            $planned = $plans[$workOrder->id][$articleId] ?? 0;
            $issued = -Quantity::parse((string) $moved);
            if ($issued <= $planned) {
                continue;
            }
            $result[] = ['number' => $workOrder->number, 'code' => $articleRows[$articleId]['code'] ?? $articleId, 'planned' => $planned, 'issued' => $issued, 'excess' => $issued - $planned];
        }
        usort($result, static fn (array $left, array $right): int => strcmp($left['number'].$left['code'], $right['number'].$right['code']));

        return $result;
    }
}
