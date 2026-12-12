<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\WorkOrderBook;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/workorder-staff: who can be assigned to a work order (right `uitvoerder`).
 */
final class WorkOrderStaffController
{
    public function __invoke(WorkOrderBook $book): JsonResponse
    {
        return new JsonResponse(['data' => $book->staff()]);
    }
}
