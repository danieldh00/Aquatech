<?php

namespace App\Domains\Purchasing;

use App\Domains\Webshop\IncomingDeliveries;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;

/**
 * The expected date of open purchase orders per article for the webshop (ADR 0093): orders that are ordered or partly
 * received, with a line that is not fully received and an expected date from today on. A date that has passed says nothing
 * about when the goods come, so it is left out and the shop falls back on "Levertijd volgt" and the lead time (Melding:
 * TAK-0532). One query.
 */
final class ShopIncomingDeliveries implements IncomingDeliveries
{
    public function expectedOn(array $articleIds, bool $atCustomer = false): array
    {
        if ($articleIds === []) {
            return [];
        }
        $rows = PurchaseOrderLine::query()
            ->join('purchase_orders', function (JoinClause $join): void {
                $join->on('purchase_orders.id', '=', 'purchase_order_lines.order_id')->on('purchase_orders.tenant_id', '=', 'purchase_order_lines.tenant_id');
            })
            ->whereIn('purchase_order_lines.article_id', $articleIds)
            ->whereIn('purchase_orders.status', [PurchaseOrder::ORDERED, PurchaseOrder::PARTLY_RECEIVED])
            ->whereColumn('purchase_order_lines.received_quantity', '<', 'purchase_order_lines.quantity')
            ->where('purchase_orders.expected_on', '>=', CarbonImmutable::now('Europe/Amsterdam')->toDateString())
            ->where(fn ($match) => $match->whereNull('purchase_orders.web_order_id')->orWhere('purchase_orders.delivery_kind', PurchaseOrder::TO_WAREHOUSE))
            ->leftJoin('delivery_locations', function (JoinClause $join): void {
                $join->on('delivery_locations.id', '=', 'purchase_orders.delivery_location_id')->on('delivery_locations.tenant_id', '=', 'purchase_orders.tenant_id');
            })
            ->groupBy('purchase_order_lines.article_id', 'delivery_locations.extra_work_days')
            ->selectRaw('purchase_order_lines.article_id, coalesce(delivery_locations.extra_work_days, 0) as extra_days, min(purchase_orders.expected_on) as expected_on')
            ->toBase()->get();
        $dates = [];
        foreach ($rows as $row) {
            if (is_string($row->article_id ?? null) && is_string($row->expected_on ?? null)) {
                $day = substr($row->expected_on, 0, 10);
                $extra = $atCustomer && is_numeric($row->extra_days ?? null) ? (int) $row->extra_days : 0;
                $day = $extra === 0 ? $day : CarbonImmutable::parse($day)->addWeekdays($extra)->toDateString();
                $dates[$row->article_id] = min($dates[$row->article_id] ?? $day, $day);
            }
        }

        return $dates;
    }
}
