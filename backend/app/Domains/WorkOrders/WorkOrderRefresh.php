<?php

namespace App\Domains\WorkOrders;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Takes over again what the work order got from its plan and its quote: the zones, the design and the nozzle settings
 * from the plan, or the planned material from the quote. Own changes and ticks in what is replaced are lost (the screen
 * asks for confirmation first). The revision goes up, so a screen that still has the old document gets a conflict.
 */
final class WorkOrderRefresh
{
    public function __construct(
        private readonly WorkOrderBook $book,
        private readonly WorkOrderStock $stock,
        private readonly PlanSource $plans,
        private readonly QuoteSource $quotes,
    ) {}

    /**
     * Zones, design and heads again from the plan of this work order.
     *
     * @return array{workOrder: WorkOrder, warnings: list<string>}
     *
     * @throws WorkOrderRefused
     */
    public function zonesFromPlan(WorkOrder $workOrder): array
    {
        // The plan is calculated first, outside the lock: the planner core can take seconds and must not hold the row.
        if ($workOrder->plan_id === null) {
            throw WorkOrderRefused::because('no_plan');
        }
        $planId = $workOrder->plan_id;
        $layout = $this->plans->zones($planId);
        if ($layout === null) {
            throw WorkOrderRefused::because('no_plan');
        }
        if (isset($layout['problems'])) {
            throw WorkOrderRefused::because('plan_failed');
        }

        return DB::transaction(function () use ($workOrder, $planId, $layout): array {
            $locked = $this->book->lock($workOrder->id);
            if ($locked->plan_id !== $planId) {
                throw WorkOrderRefused::because('no_plan');
            }
            $data = WorkOrderData::clean([...$locked->data, 'zones' => $layout['zones'], 'heads' => $layout['heads'], 'design' => $layout['design'] ?? $locked->data['design']]);
            $locked->data = $data;
            $locked->plan_title = mb_substr($layout['title'], 0, 200);
            $locked->revision++;
            $locked->save();

            return ['workOrder' => $this->book->fresh($locked->id), 'warnings' => $layout['warnings']];
        });
    }

    /**
     * The planned material again from the quote of this work order.
     *
     * @throws WorkOrderRefused
     */
    public function materialsFromQuote(WorkOrder $workOrder, ?User $actor): WorkOrder
    {
        return DB::transaction(function () use ($workOrder, $actor): WorkOrder {
            $locked = $this->book->lock($workOrder->id);
            if ($locked->quote_id === null) {
                throw WorkOrderRefused::because('no_quote');
            }
            $quote = $this->quotes->forWorkOrder($locked->quote_id);
            if ($quote === null) {
                throw WorkOrderRefused::because('quote_not_found');
            }
            $locked->data = WorkOrderData::clean([...$locked->data, 'materials' => WorkOrderBook::materialsFromQuote($quote['lines'])]);
            $locked->revision++;
            $locked->save();
            $this->stock->sync($locked, $actor);

            return $this->book->fresh($locked->id);
        });
    }
}
