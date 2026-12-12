<?php

namespace App\Domains\Stock\Freight\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Stock\Freight\FreightInvoices;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Books a freight invoice on the chosen receipts: the cost of what is still in stock goes up by its share; what was
 * already issued keeps its cost. Selling prices do not follow.
 */
final class StoreFreightInvoiceController
{
    public function __invoke(FreightInvoiceRequest $request, FreightInvoices $invoices, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $booked = $invoices->book($request->invoice(), $actor->id, $actor->name);
        $audit->record('freight.invoice_booked', $actor->id, [
            'number' => $booked['invoice']->invoice_number, 'amount_cents' => $booked['invoice']->amount_cents,
            'layers' => count($booked['plan']['lines']), 'basis' => $booked['plan']['basis'],
        ]);

        return new JsonResponse([...FreightInvoices::invoiceView($booked['invoice']), ...$booked['plan']], 201);
    }
}
