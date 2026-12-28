<?php

namespace App\Domains\Invoices\Http\Payments;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\OpenAmount;
use App\Domains\Invoices\Payments\InvoicePayments;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Webshop\Orders\PaymentProviderError;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The invoices of the signed-in customer in Mijn portaal with "Nu betalen" (ADR 0053): only final and paid invoices
 * of the customer card of this account (no drafts, no credit notes). An invoice of someone else is 404.
 */
final class PortalInvoicesController
{
    public function __construct(private readonly InvoicePayments $payments, private readonly CustomerDirectory $customers) {}

    public function index(Request $request): JsonResponse
    {
        $customerId = $this->customer($request);
        $online = $this->payments->enabled();
        $rows = Invoice::query()->select(Invoice::COLUMNS)->selectRaw(OpenAmount::SQL.' as open_cents')->where('customer_id', $customerId)->where('kind', Invoice::INVOICE)
            ->whereIn('status', [Invoice::FINAL, Invoice::PAID])->orderByDesc('invoice_date')->orderByDesc('number')->limit(200)->get();

        $invoices = $rows->map(static function (Invoice $invoice) use ($online): array {
            $open = $invoice->getAttribute('open_cents');
            $open = InvoicePayments::payable($invoice) && is_numeric($open) ? max(0, (int) $open) : 0;

            return [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'invoice_date' => $invoice->invoice_date->toDateString(),
                'due_date' => $invoice->due_date->toDateString(),
                'total_cents' => $invoice->total_cents,
                'outstanding_cents' => $open,
                'status' => $invoice->status,
                'overdue' => $invoice->status === Invoice::FINAL && $invoice->credited_at === null && $invoice->due_date->endOfDay()->isPast(),
                'paid_at' => $invoice->paid_at?->toIso8601ZuluString(),
                'credited' => $invoice->credited_at !== null,
                'payable' => $online && $open > 0,
            ];
        })->values()->all();

        return new JsonResponse(['invoices' => $invoices, 'online' => $online], 200, ['Cache-Control' => 'no-store']);
    }

    /** Starts (or picks up) the payment and gives the page of Mollie to go to. */
    public function pay(Request $request, string $id): JsonResponse
    {
        $started = $this->payments->start($this->own($request, $id));
        if (isset($started['error'])) {
            return new JsonResponse(['message' => $started['error']], $started['status'] ?? 502);
        }

        return new JsonResponse(['checkout_url' => $started['checkout_url'] ?? null, 'paid' => $started['paid'] ?? false]);
    }

    /** After returning from Mollie: asks Mollie and gives the state of the invoice. */
    public function check(Request $request, string $id, InvoiceBook $book): JsonResponse
    {
        $invoice = $this->own($request, $id);
        try {
            $this->payments->sync($invoice);
        } catch (PaymentProviderError) {
            return new JsonResponse(['message' => 'De status van de betaling is nu niet op te vragen. Is hij gelukt, dan verwerken we hem vanzelf.'], 502);
        }

        return new JsonResponse(['status' => $book->fresh($invoice->id)->status]);
    }

    private function customer(Request $request): string
    {
        $user = $request->user();

        return ($user instanceof User ? $this->customers->idForUser($user->id) : null) ?? throw new NotFoundHttpException;
    }

    private function own(Request $request, string $id): Invoice
    {
        $invoice = Invoice::query()->select(Invoice::COLUMNS)->whereKey($id)->where('customer_id', $this->customer($request))
            ->where('kind', Invoice::INVOICE)->where('status', '!=', Invoice::DRAFT)->first();

        return $invoice ?? throw new NotFoundHttpException;
    }
}
