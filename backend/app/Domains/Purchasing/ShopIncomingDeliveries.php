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
    public function expectedOn(array $articleIds): array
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
            ->groupBy('purchase_order_lines.article_id')
            ->selectRaw('purchase_order_lines.article_id, min(purchase_orders.expected_on) as expected_on')
            ->toBase()->get();
        $dates = [];
        foreach ($rows as $row) {
            if (is_string($row->article_id ?? null) && is_string($row->expected_on ?? null)) {
                $dates[$row->article_id] = substr($row->expected_on, 0, 10);
            }
        }

        return $dates;
    }
}
