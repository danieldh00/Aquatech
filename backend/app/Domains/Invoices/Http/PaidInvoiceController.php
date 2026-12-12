<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceLifecycle;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * Marks a final invoice paid (on a date) or open again.
 */
final class PaidInvoiceController
{
    public function __invoke(PaidInvoiceRequest $request, Invoice $invoice, InvoiceLifecycle $lifecycle): JsonResponse
    {
        $user = $request->user();
        $date = $request->filled('date') ? CarbonImmutable::createFromFormat('!Y-m-d', $request->string('date')->toString(), 'Europe/Amsterdam') : null;
        $result = $lifecycle->setPaid($invoice, $request->boolean('paid'), $date?->setTime(12, 0), $user instanceof User ? $user : null, $request->boolean('confirm_online'));

        return new JsonResponse(ShowInvoiceController::payload($result));
    }
}
