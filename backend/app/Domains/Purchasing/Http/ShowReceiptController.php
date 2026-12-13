<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\GoodsReceipts;
use App\Domains\Purchasing\PurchaseOrder;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/orderpick/receipts/{order}: one order to receive with its lines and scan codes (409 `not_receivable`).
 */
final class ShowReceiptController
{
    public function __invoke(PurchaseOrder $order, GoodsReceipts $receipts): JsonResponse
    {
        return new JsonResponse(['order' => $receipts->detail($order)], 200, ['Cache-Control' => 'no-store']);
    }
}
