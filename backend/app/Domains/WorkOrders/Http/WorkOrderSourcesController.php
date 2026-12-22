<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\OrderSource;
use App\Domains\WorkOrders\QuoteSource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/workorder-sources/quotes and /orders: what a new work order can be made from (Melding: TAK-0353), newest first.
 * Without `offertes.alle` only the user's own quotes.
 */
final class WorkOrderSourcesController
{
    private const int LIMIT = 50;

    /**
     * Accepted quotes without a work order.
     */
    public function quotes(WorkOrderSourcesRequest $request, QuoteSource $quotes): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return new JsonResponse(['data' => $quotes->plannable($request->string('q')->toString(), $user->hasRight('offertes.alle') ? null : $user->id, self::LIMIT)]);
    }

    /**
     * Open sales orders without a work order.
     */
    public function orders(WorkOrderSourcesRequest $request, OrderSource $orders): JsonResponse
    {
        return new JsonResponse(['data' => $orders->plannable($request->string('q')->toString(), self::LIMIT)]);
    }
}
