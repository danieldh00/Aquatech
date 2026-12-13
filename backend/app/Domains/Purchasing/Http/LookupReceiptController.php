<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\GoodsReceipts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/orderpick/receipts/lookup?code=: the orders a scanned order number, reference or article points at.
 */
final class LookupReceiptController
{
    public function __invoke(Request $request, GoodsReceipts $receipts): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:200']]);

        return new JsonResponse($receipts->lookup($request->string('code')->toString()), 200, ['Cache-Control' => 'no-store']);
    }
}
