<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\InvoiceExport;
use Illuminate\Http\Response;

/**
 * Excel of the final invoices for the bookkeeping: one row per invoice and revenue category, with ledger account.
 */
final class ExportInvoicesController
{
    public function __invoke(ExportInvoicesRequest $request, InvoiceExport $export): Response
    {
        $from = $request->filled('from') ? $request->string('from')->toString() : null;
        $to = $request->filled('to') ? $request->string('to')->toString() : null;
        $file = $export->workbook($from, $to, $request->boolean('only_new'));

        return new Response($file, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="facturen-export.xlsx"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
