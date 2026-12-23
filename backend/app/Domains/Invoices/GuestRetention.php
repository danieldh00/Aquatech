<?php

namespace App\Domains\Invoices;

use App\Domains\Webshop\GuestOrderData;
use App\Domains\WorkOrders\GuestWorkOrderData;
use App\Domains\WorkOrders\WorkOrderPersonData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The daily retention of webshop guests without customer card (Melding: TAK-0334): draft invoices of the guest orders
 * past the retention period and of their work orders are anonymised first (they are found through those orders), then the
 * work orders and the orders themselves.
 * Final invoices stay (fiscal retention).
 */
final class GuestRetention
{
    public function __construct(private readonly GuestOrderData $orders, private readonly GuestWorkOrderData $workOrders) {}

    /**
     * @return array<string, int> counts per kind; empty when the period is 0 (never)
     */
    public function run(int $days): array
    {
        if ($days <= 0) {
            return [];
        }

        return DB::transaction(function () use ($days): array {
            $drafts = GuestInvoiceData::scrubDrafts(Invoice::query()->where(fn (Builder $query): Builder => $query->whereIn('web_order_id', $this->orders->retention($days)->select('id'))
                ->orWhereIn('work_order_id', $this->workOrders->retention($days)->select('id'))));
            $workOrders = WorkOrderPersonData::scrub($this->workOrders->retention($days));

            return [...$this->orders->applyRetention($days), ...$workOrders, 'invoices' => $drafts];
        });
    }
}
