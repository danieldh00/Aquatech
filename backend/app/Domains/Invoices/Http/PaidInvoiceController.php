<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceLifecycle;
use App\Domains\Invoices\Payments\InvoicePayments;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * Marks a final invoice paid (on a date) or open again. An invoice paid online that is put back to open keeps its
 * payment visible as `teruggezet`, so Mollie never makes it paid again (ADR 0053).
 */
final class PaidInvoiceController
{
    public function __invoke(PaidInvoiceRequest $request, Invoice $invoice, InvoiceLifecycle $lifecycle, InvoicePayments $payments): JsonResponse
    {
        $user = $request->user();
        $date = $request->filled('date') ? CarbonImmutable::createFromFormat('!Y-m-d', $request->string('date')->toString(), 'Europe/Amsterdam') : null;
        $wasOnline = $invoice->paid_via === 'online';
        $result = $lifecycle->setPaid($invoice, $request->boolean('paid'), $date?->setTime(12, 0), $user instanceof User ? $user : null, $request->boolean('confirm_online'));
        if (! $request->boolean('paid') && $wasOnline) {
            $payments->revertedByHand($result);
        }

        return new JsonResponse(ShowInvoiceController::payload($result));
    }
}
