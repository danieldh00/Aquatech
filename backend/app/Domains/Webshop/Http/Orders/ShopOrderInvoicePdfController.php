<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderInvoices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The PDF of the final invoice of an order for the shop (ADR 0081), with the same access as the order itself. Never a
 * draft: without a final invoice 404.
 */
final class ShopOrderInvoicePdfController
{
    public function __invoke(Request $request, string $order, OrderInvoices $invoices): Response|JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null || ! OrderAccess::allows($found, $request)) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'order_not_found'], 404);
        }
        $pdf = $invoices->pdfFor($found->id);
        if ($pdf === null) {
            return new JsonResponse(['message' => __('webshop.invoice_not_found'), 'code' => 'invoice_not_found'], 404);
        }

        return new Response($pdf['body'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf['name'].'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
