<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\Documents\InvoiceComparison;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Purchasing\Documents\OrderDocumentMatcher;
use App\Domains\Purchasing\Documents\SupplierDocumentReading;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderLine;
use App\Domains\Stock\Freight\FreightInvoices;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/purchasing/orders/{order}/invoice/read: reads an invoice (or other document) that came after a receipt and
 * compares it with what was booked, per line in quantity and price (Melding: TAK-0021). Nothing changes here; the user
 * confirms the prices with apply. Articles are linked with the supplier of the order.
 */
final class ReadOrderInvoiceController
{
    public function __invoke(Request $request, PurchaseOrder $order, SupplierDocumentReading $reading, OrderDocumentMatcher $matcher, FreightInvoices $freight, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! in_array($order->status, [PurchaseOrder::RECEIVED, PurchaseOrder::PARTLY_RECEIVED], true)) {
            return new JsonResponse(['code' => 'not_received', 'message' => 'Een factuur lees je in op een ontvangen order.'], 409, ['Cache-Control' => 'no-store']);
        }
        $bytes = ReadOrderDocumentController::upload($request);
        try {
            $read = $reading->read($bytes);
        } catch (OrderDocumentFailed $error) {
            return ReadOrderDocumentController::failed($error, $audit, $user, 'purchasing.invoice_read_failed');
        }
        $proposal = $matcher->match($read['answer'], $order->supplier_id);
        $lines = PurchaseOrderLine::query()->where('order_id', $order->id)->orderBy('position')->get()->all();
        $comparison = InvoiceComparison::compare($order, $lines, $proposal, $freight->summaryForSource('inkoop:'.$order->number)['amount_cents']);
        $audit->record('purchasing.invoice_read', $user->id, ['order' => $order->number, 'lines' => count($proposal['lines'])]);

        return new JsonResponse(['comparison' => $comparison, 'model' => $read['model']], 200, ['Cache-Control' => 'no-store']);
    }
}
