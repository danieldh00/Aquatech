<?php

namespace App\Domains\Invoices;

use App\Domains\Invoices\Pdf\InvoicePdf;
use App\Domains\Webshop\Orders\OrderInvoices;

/**
 * The read port of the webshop on invoices (ADR 0091): the final invoice of a webshop order, as data and as PDF.
 * Drafts and credit notes never leave this class; the newest final invoice counts when there were more.
 */
final class WebOrderInvoiceDocuments implements OrderInvoices
{
    public function __construct(private readonly InvoiceBook $book, private readonly InvoicePdf $pdf) {}

    public function finalFor(string $orderId): ?array
    {
        $invoice = $this->finalInvoice($orderId);
        if ($invoice === null || $invoice->number === null) {
            return null;
        }

        return [
            'number' => $invoice->number,
            'date' => $invoice->invoice_date->toDateString(),
            'status' => $invoice->status,
            'total_cents' => $invoice->total_cents,
        ];
    }

    public function pdfFor(string $orderId): ?array
    {
        $invoice = $this->finalInvoice($orderId);
        if ($invoice === null || $invoice->number === null) {
            return null;
        }
        $full = $this->book->fresh($invoice->id);

        return ['name' => InvoicePdf::fileName($full), 'body' => $this->pdf->render($full)];
    }

    public function hasOpenSupplement(string $orderId): bool
    {
        // A draft still has to be sent and paid; a final one counts while something is open, so not after a full credit note.
        return Invoice::query()->where('web_order_id', $orderId)->where('kind', Invoice::INVOICE)->whereNotNull('web_order_change_id')
            ->where(static fn ($query) => $query->where('status', Invoice::DRAFT)->orWhereRaw(OpenAmount::SQL.' > 0'))->exists();
    }

    public function supplementedChanges(string $orderId): array
    {
        return array_values(array_filter(Invoice::query()->where('web_order_id', $orderId)->where('kind', Invoice::INVOICE)->whereNotNull('web_order_change_id')
            ->pluck('web_order_change_id')->all(), is_string(...)));
    }

    private function finalInvoice(string $orderId): ?Invoice
    {
        return Invoice::query()->select(['id', 'number', 'status', 'invoice_date', 'total_cents'])
            ->where('web_order_id', $orderId)->where('kind', Invoice::INVOICE)->where('status', '!=', Invoice::DRAFT)
            ->orderByDesc('finalized_at')->orderByDesc('id')->first();
    }
}
