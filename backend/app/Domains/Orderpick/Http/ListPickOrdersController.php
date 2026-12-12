<?php

namespace App\Domains\Orderpick\Http;

use App\Domains\Orderpick\Picking;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/orderpick/orders: the orders to pick, oldest first, without prices or customer details.
 */
final class ListPickOrdersController
{
    public function __invoke(Picking $picking): JsonResponse
    {
        return new JsonResponse($picking->list(), 200, ['Cache-Control' => 'no-store']);
    }
}
