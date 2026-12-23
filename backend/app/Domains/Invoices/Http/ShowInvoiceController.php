<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\Payments\InvoicePayments;
use App\Domains\Invoices\Reminders\PaymentReminders;
use App\Domains\Klanten\CustomerDirectory;
use Illuminate\Http\JsonResponse;

/**
 * One invoice with its lines, the invoice it credits, its credit notes, its online payments and its payment reminders.
 */
final class ShowInvoiceController
{
    public function __invoke(Invoice $invoice, InvoiceBook $book): JsonResponse
    {
        return new JsonResponse(self::payload($book->fresh($invoice->id)));
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(Invoice $invoice): array
    {
        $creditOf = null;
        if ($invoice->credit_of_id !== null) {
            $number = Invoice::query()->whereKey($invoice->credit_of_id)->value('number');
            $creditOf = ['number' => is_string($number) ? $number : null];
        }
        $credits = [];
        foreach (Invoice::query()->select(['id', 'number', 'status'])->where('credit_of_id', $invoice->id)->orderBy('created_at')->get() as $credit) {
            $credits[] = ['id' => $credit->id, 'number' => $credit->number, 'status' => $credit->status];
        }

        return [
            ...InvoiceData::full($invoice, $creditOf, $credits),
            // The choice "Btw verlegd" stays on the screen of a draft, also while it is off.
            'reverse_charge_allowed' => $invoice->status === Invoice::DRAFT && app(CustomerDirectory::class)->reverseChargeAllowed($invoice->customer_id),
            'online_payments' => InvoicePayments::attempts($invoice->id),
            'reminders' => PaymentReminders::history($invoice->id),
        ];
    }
}
