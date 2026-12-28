<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceLifecycle;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * Follow-up of an open invoice (Melding: TAK-0540): handed over on paper, and no payment reminder until a day. Only
 * the fields that are sent change.
 */
final class InvoiceFollowUpController
{
    public function __invoke(InvoiceFollowUpRequest $request, Invoice $invoice, InvoiceLifecycle $lifecycle): JsonResponse
    {
        $user = $request->user();
        $changes = [];
        if ($request->has('handed_over')) {
            $changes['handed_over_at'] = $request->boolean('handed_over') ? ($invoice->handed_over_at ?? CarbonImmutable::now()) : null;
        }
        if ($request->has('no_reminder_until')) {
            $changes['no_reminder_until'] = $request->filled('no_reminder_until') ? CarbonImmutable::parse($request->string('no_reminder_until')->toString()) : null;
        }

        return new JsonResponse(ShowInvoiceController::payload($lifecycle->followUp($invoice, $changes, $user instanceof User ? $user : null)));
    }
}
