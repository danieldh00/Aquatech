<?php

namespace App\Domains\Invoices\Visma\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\Visma\VismaSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sends one final invoice to Visma by hand (in the same queue per organisation as a round).
 */
final class PushVismaInvoiceController
{
    public function __invoke(Request $request, Invoice $invoice, VismaSync $sync, AuditLog $audit): JsonResponse
    {
        $record = $sync->pushOne($invoice, Origin::of($request));
        $audit->record('factuur_naar_visma', Origin::user($request)->id, ['invoice' => $invoice->id, 'number' => $invoice->number]);

        return new JsonResponse(VismaInvoiceData::of($record));
    }
}
