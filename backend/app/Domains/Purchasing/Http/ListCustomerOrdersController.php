<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\CustomerOrders\CustomerOrderSupply;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * GET /api/purchasing/customer-orders[?web_order_id=]: the purchase orders for customer orders (Melding: TAK-0022), for
 * the order detail and the backorders overview.
 */
final class ListCustomerOrdersController
{
    public function __invoke(Request $request, CustomerOrderSupply $supply, OrderData $data): JsonResponse
    {
        $request->validate(['web_order_id' => ['nullable', 'uuid']]);
        $webOrderId = $request->filled('web_order_id') ? $request->string('web_order_id')->toString() : null;
        $rows = $supply->list($webOrderId);
        $details = $data->details(new Collection(array_map(static fn (array $row) => $row['order'], $rows)));
        $items = [];
        foreach ($rows as $index => $row) {
            $items[] = [...$details[$index], 'web_order_number' => $row['web_order_number']];
        }

        return new JsonResponse(['items' => $items], 200, ['Cache-Control' => 'no-store']);
    }
}
