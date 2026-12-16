<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Articles\Article;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderLine;
use App\Domains\Purchasing\Quantity;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/purchasing/articles/{article}/incoming: what of an article is on the way (Melding: TAK-0036, artikelscherm in
 * the mobile app): the open quantity per placed order that comes to our warehouse, with its expected arrival. Concepts
 * are not on the way yet. No prices. All open lines count for the total (one article has few open orders); only the
 * list is cut off at LIMIT.
 */
final class ShowArticleIncomingController
{
    private const int LIMIT = 20;

    public function __invoke(Article $article): JsonResponse
    {
        $lines = PurchaseOrderLine::query()
            ->join('purchase_orders', function (JoinClause $join): void {
                $join->on('purchase_orders.id', '=', 'purchase_order_lines.order_id')
                    ->on('purchase_orders.tenant_id', '=', 'purchase_order_lines.tenant_id');
            })
            ->where('purchase_order_lines.article_id', $article->id)
            ->whereIn('purchase_orders.status', [PurchaseOrder::ORDERED, PurchaseOrder::PARTLY_RECEIVED])
            ->where(fn ($match) => $match->whereNull('purchase_orders.web_order_id')->orWhere('purchase_orders.delivery_kind', PurchaseOrder::TO_WAREHOUSE))
            ->orderBy('purchase_orders.expected_on')->orderBy('purchase_orders.number')
            ->get(['purchase_order_lines.order_id', 'purchase_order_lines.quantity', 'purchase_order_lines.received_quantity', 'purchase_order_lines.pack_qty', 'purchase_orders.number', 'purchase_orders.expected_on']);
        $total = 0;
        $orders = [];
        foreach ($lines as $line) {
            $open = $line->openUnits();
            if ($open <= 0) {
                continue;
            }
            $total += $open;
            $id = $line->order_id;
            if (! isset($orders[$id])) {
                $expected = $line->getAttribute('expected_on');
                $number = $line->getAttribute('number');
                $orders[$id] = ['id' => $id, 'number' => is_string($number) ? $number : '', 'expected_on' => is_string($expected) ? substr($expected, 0, 10) : null, 'units' => 0];
            }
            $orders[$id]['units'] += $open;
        }
        $list = array_map(static fn (array $order): array => [
            'id' => $order['id'], 'number' => $order['number'], 'expected_on' => $order['expected_on'], 'open' => Quantity::format($order['units']),
        ], array_slice(array_values($orders), 0, self::LIMIT));

        return new JsonResponse(['open' => Quantity::format($total), 'orders' => $list], 200, ['Cache-Control' => 'no-store']);
    }
}
