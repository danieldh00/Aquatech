<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;

/**
 * GET /api/purchasing/orders/{order}/document: the supplier PDF kept with the order, to open in the browser.
 */
final class ShowOrderDocumentController
{
    public function __invoke(PurchaseOrder $order): Response|JsonResponse
    {
        $document = PurchaseOrderDocument::query()->select(['id', 'name', 'data'])->where('order_id', $order->id)->first();
        if ($document === null) {
            return new JsonResponse(['message' => __('purchasing.document_missing'), 'code' => 'not_found'], 404);
        }

        return new Response(Crypt::decryptString($document->data), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.str_replace(['"', '\\', "\r", "\n"], '', $document->name).'"',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
