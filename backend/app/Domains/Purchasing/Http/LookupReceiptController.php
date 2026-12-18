<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\GoodsReceipts;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/orderpick/receipts/lookup?code=: the orders a scanned order number, reference or article points at.
 */
final class LookupReceiptController
{
    public function __invoke(LookupReceiptRequest $request, GoodsReceipts $receipts): JsonResponse
    {

        return new JsonResponse($receipts->lookup($request->string('code')->toString()), 200, ['Cache-Control' => 'no-store']);
    }
}
