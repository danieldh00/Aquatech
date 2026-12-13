<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\GoodsReceipts;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/orderpick/receipts: the ordered orders the warehouse can receive (no prices).
 */
final class ListReceiptsController
{
    public function __invoke(GoodsReceipts $receipts): JsonResponse
    {
        return new JsonResponse(['data' => $receipts->list()], 200, ['Cache-Control' => 'no-store']);
    }
}
