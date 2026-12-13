<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\Quantity;
use App\Domains\Purchasing\ReorderProposal;
use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Http\JsonResponse;

/**
 * The purchase proposal as it is now: articles below their minimum, what to order and at which supplier.
 */
final class ShowProposalController
{
    public function __invoke(ReorderProposal $proposal, SupplierDirectory $suppliers): JsonResponse
    {
        $items = $proposal->items();
        $names = $suppliers->names(array_values(array_unique(array_filter(array_column($items, 'supplier_id'), is_string(...)))));
        $rows = [];
        $total = null;
        foreach ($items as $item) {
            if ($item['amount_cents'] !== null) {
                $total = ($total ?? 0) + $item['amount_cents'];
            }
            $rows[] = [
                'article_id' => $item['article_id'],
                'code' => $item['code'],
                'name' => $item['name'],
                'unit' => $item['unit'],
                'available' => Quantity::format($item['available_units']),
                'min_qty' => Quantity::format($item['min_units']),
                'target' => Quantity::format($item['target_units']),
                'incoming' => Quantity::format($item['incoming_units']),
                'backorder' => Quantity::format($item['backorder_units']),
                'backorder_orders' => $item['backorder_orders'],
                'pack_plan' => $item['pack_plan'],
                'order_quantity' => Quantity::format($item['order_units']),
                'unit_cost_cents' => $item['unit_cost_cents'],
                'amount_cents' => $item['amount_cents'],
                'supplier' => $item['supplier_id'] === null ? null : ['id' => $item['supplier_id'], 'name' => $names[$item['supplier_id']] ?? ''],
                'supplier_sku' => $item['supplier_sku'],
            ];
        }

        return new JsonResponse(['items' => $rows, 'total_cents' => $total]);
    }
}
