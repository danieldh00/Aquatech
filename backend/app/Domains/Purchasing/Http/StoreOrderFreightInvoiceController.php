<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Stock\Freight\FreightConflict;
use App\Domains\Stock\Freight\FreightInvoices;
use App\Domains\Stock\Freight\Http\FreightInvoiceRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Books a freight invoice on everything received of a purchase order (ADR 0120): it replaces the freight of the slip or
 * the estimate and updates the cost of what is still in stock. Several invoices on one order add up.
 */
final class StoreOrderFreightInvoiceController
{
    public function __invoke(FreightInvoiceRequest $request, PurchaseOrder $order, FreightInvoices $invoices, OrderData $data, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $layerIds = $invoices->layerIdsForSource('inkoop:'.$order->number);
        if ($layerIds === []) {
            throw new FreightConflict('nothing_received', 'Deze order heeft nog niets ontvangen, dus er is geen vracht om te verdelen.');
        }
        $booked = $invoices->book($request->invoice($layerIds), $actor->id, $actor->name);
        $audit->record('freight.invoice_booked', $actor->id, [
            'number' => $booked['invoice']->invoice_number, 'amount_cents' => $booked['invoice']->amount_cents,
            'order' => $order->number, 'basis' => $booked['plan']['basis'],
        ]);

        return new JsonResponse(['invoice' => [...FreightInvoices::invoiceView($booked['invoice']), ...$booked['plan']], 'order' => $data->detail($order->refresh())], 201);
    }
}
