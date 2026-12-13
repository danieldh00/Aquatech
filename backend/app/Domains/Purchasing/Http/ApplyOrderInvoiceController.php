<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\InvoicePrices;
use App\Domains\Purchasing\PurchaseOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/purchasing/orders/{order}/invoice/apply: puts the confirmed prices of an invoice through on the order
 * lines, the cost layers of what was received and, for the newest receipt, the purchase price of the article
 * (Melding: TAK-0021).
 */
final class ApplyOrderInvoiceController
{
    public function __invoke(ApplyInvoiceRequest $request, PurchaseOrder $order, InvoicePrices $prices, OrderData $data, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $changed = $prices->apply($order, $request->entries(), $request->documentNumber(), $user->id);
        $audit->record('purchasing.invoice_prices_applied', $user->id, ['order' => $order->number, 'lines' => $changed]);

        return new JsonResponse(['order' => $data->detail($order->refresh()), 'changed' => $changed]);
    }
}
