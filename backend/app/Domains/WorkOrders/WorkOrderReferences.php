<?php

namespace App\Domains\WorkOrders;

/**
 * Number and customer of work orders for the domain Stock, which knows only their ids (Melding: TAK-0543).
 */
final class WorkOrderReferences
{
    /**
     * `closed`: it holds no stock any more (cancelled, deleted, or the nacalculatie is final). A work order that is Gereed
     * still holds its material until then (ADR 0170).
     *
     * @param  list<string>  $ids
     * @return array<string, array{number: string, customer: string, closed: bool}>
     */
    public function byIds(array $ids): array
    {
        $found = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $final = WorkOrderCostingRecord::query()->whereIn('work_order_id', $chunk)->where('status', WorkOrderCostingRecord::FINAL)->pluck('id', 'work_order_id');
            foreach (WorkOrder::query()->select(['id', 'number', 'customer_name', 'status', 'deleted_at'])->whereIn('id', $chunk)->get() as $workOrder) {
                $found[$workOrder->id] = [
                    'number' => $workOrder->number,
                    'customer' => (string) $workOrder->customer_name,
                    'closed' => $workOrder->deleted_at !== null || $workOrder->status === WorkOrder::CANCELLED || $final->has($workOrder->id),
                ];
            }
        }

        return $found;
    }
}
