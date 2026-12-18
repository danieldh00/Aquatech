<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\WebOrderInvoicer;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The invoice of a webshop order, for the order detail (right `facturen`): GET shows the invoice or null, POST makes it
 * by hand (when the automatic invoice failed or is off for now). An order that is neither paid nor shipped gets none.
 */
final class WebOrderInvoiceController
{
    public function show(string $order): JsonResponse
    {
        $found = self::order($order);

        return new JsonResponse(['invoice' => self::summary($found->id), 'invoices' => self::summaries($found->id)]);
    }

    public function store(Request $request, string $order, WebOrderInvoicer $invoicer, AuditLog $audit): JsonResponse
    {
        $found = self::order($order);
        $existing = self::summary($found->id);
        if ($existing !== null) {
            return new JsonResponse(['invoice' => $existing], 200);
        }
        $invoice = $invoicer->invoice($found->id);
        if ($invoice === null) {
            return new JsonResponse(['message' => __('webshop.invoice_not_possible'), 'code' => 'invoice_not_possible'], 409);
        }
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('webshop.order_invoiced', $actor->id, ['order' => $found->number, 'invoice' => $invoice->number]);

        return new JsonResponse(['invoice' => InvoiceData::summary($invoice)], 201);
    }

    private static function order(string $id): WebOrder
    {
        return WebOrder::query()->select(['id', 'number'])->findOrFail($id);
    }

    /**
     * All invoices of the order (one per shipment for an order on account), oldest first.
     *
     * @return list<array<string, mixed>>
     */
    private static function summaries(string $orderId): array
    {
        $summaries = [];
        foreach (Invoice::query()->select(Invoice::LIST_COLUMNS)->where('web_order_id', $orderId)->where('kind', Invoice::INVOICE)->orderBy('created_at')->orderBy('id')->get() as $invoice) {
            $summaries[] = InvoiceData::summary($invoice);
        }

        return $summaries;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function summary(string $orderId): ?array
    {
        $invoice = Invoice::query()->select(Invoice::LIST_COLUMNS)->where('web_order_id', $orderId)->where('kind', Invoice::INVOICE)->whereNull('web_order_change_id')->orderBy('created_at')->orderBy('id')->first();

        return $invoice === null ? null : InvoiceData::summary($invoice);
    }
}
