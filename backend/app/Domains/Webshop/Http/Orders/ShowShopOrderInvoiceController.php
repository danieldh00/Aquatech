<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderInvoices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The final invoice of an order for the shop (ADR 0081): number, date and status, with the same access as the order
 * itself (own customer or guest token). Unknown order or no final invoice yet: 404.
 */
final class ShowShopOrderInvoiceController
{
    public function __invoke(Request $request, string $order, OrderInvoices $invoices): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null || ! OrderAccess::allows($found, $request)) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'order_not_found'], 404);
        }
        $invoice = $invoices->finalFor($found->id);
        if ($invoice === null) {
            return new JsonResponse(['message' => __('webshop.invoice_not_found'), 'code' => 'invoice_not_found'], 404);
        }

        return new JsonResponse(['invoice' => $invoice]);
    }
}
