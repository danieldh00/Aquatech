<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\InvoiceExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * Marks the invoices of an export as exported, so "alleen nieuwe" skips them next time.
 */
final class MarkExportedController
{
    public function __invoke(MarkExportedRequest $request, InvoiceExport $export): JsonResponse
    {
        $from = $request->filled('from') ? $request->string('from')->toString() : null;
        $to = $request->filled('to') ? $request->string('to')->toString() : null;

        return new JsonResponse(['marked' => $export->mark($from, $to, $request->boolean('only_new'), CarbonImmutable::parse($request->string('exported_at')->toString()))]);
    }
}
