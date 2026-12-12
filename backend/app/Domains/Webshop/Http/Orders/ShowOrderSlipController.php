<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderSlips;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /api/shop/orders/{order}/packing-slip: the customer's own packing slip as PDF, only for its own customer
 * (ADR 0093). Never cached, never shown inline by an intermediary.
 */
final class ShowOrderSlipController
{
    public function __invoke(Request $request, string $order, OrderSlips $slips): Response|JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null || $found->customer_id === null || ! $found->dropshipping || ! OrderAccess::allows($found, $request)) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'order_not_found'], 404);
        }
        $slip = $slips->read($found->id);
        if ($slip === null) {
            return new JsonResponse(['message' => __('webshop.slip_not_found'), 'code' => 'slip_not_found'], 404);
        }

        return new Response($slip['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.(preg_replace('/[^\w .()-]/', '', $slip['name']) ?? 'pakbon.pdf').'"',
            'Cache-Control' => 'no-store',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
