<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\CustomerOrders\CustomerOrderSupply;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/purchasing/customer-orders/generate {web_order_id}: prepares the concepts for a customer order again, for
 * example after "Laten leveren door leverancier" was ticked later (Melding: TAK-0022). An existing order stays.
 */
final class GenerateCustomerOrdersController
{
    public function __invoke(Request $request, CustomerOrderSupply $supply, AuditLog $audit): JsonResponse
    {
        $request->validate(['web_order_id' => ['required', 'uuid']]);
        /** @var User $actor */
        $actor = $request->user();
        $result = $supply->generate($request->string('web_order_id')->toString(), $actor->id);
        $audit->record('purchasing.customer_orders_prepared', $actor->id, ['created' => count($result['created'])]);

        return new JsonResponse($result, $result['created'] === [] ? 200 : 201);
    }
}
