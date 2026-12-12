<?php

namespace App\Domains\Orderpick\Http;

use App\Domains\Orderpick\Picking;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/orderpick/orders/{order}: one order to pick, its open lines on warehouse order and its shipments.
 */
final class ShowPickOrderController
{
    public function __invoke(string $order, Picking $picking): JsonResponse
    {
        return new JsonResponse(['order' => $picking->detail($order)], 200, ['Cache-Control' => 'no-store']);
    }
}
