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
 * by hand (when the automatic invoice failed or is off for now), also for a later delivery that has none yet. An order that is neither paid nor shipped gets none.
 */
final class WebOrderInvoiceController
{
    public function show(string $order, WebOrderInvoicer $invoicer): JsonResponse
    {
        return new JsonResponse(self::answer(self::order($order), $invoicer));
    }

    public function store(Request $request, string $order, WebOrderInvoicer $invoicer, AuditLog $audit): JsonResponse
    {
        $found = self::order($order);
        $before = array_column(self::summaries($found->id), 'id');
        // Also with an invoice there already: a later delivery can still miss its own. The invoicer makes only what is missing.
        $invoicer->invoice($found->id);
        $answer = self::answer($found, $invoicer);
        $made = array_values(array_filter($answer['invoices'], static fn (array $row): bool => ! in_array($row['id'], $before, true)));
        if ($made === []) {
            return $before === [] || $answer['missing_deliveries'] > 0
                ? new JsonResponse(['message' => __('webshop.invoice_not_possible'), 'code' => 'invoice_not_possible'], 409)
                : new JsonResponse($answer, 200);
        }
        /** @var User $actor */
        $actor = $request->user();
        foreach ($made as $row) {
            $audit->record('webshop.order_invoiced', $actor->id, ['order' => $found->number, 'invoice' => is_string($row['number'] ?? null) ? $row['number'] : null]);
        }

        return new JsonResponse($answer, 201);
    }

    /**
     * @return array{invoice: array<string, mixed>|null, invoices: list<array<string, mixed>>, missing_deliveries: int}
     */
    private static function answer(WebOrder $order, WebOrderInvoicer $invoicer): array
    {
        return ['invoice' => self::summary($order->id), 'invoices' => self::summaries($order->id), 'missing_deliveries' => $invoicer->missingDeliveries($order)];
    }

    private static function order(string $id): WebOrder
    {
        return WebOrder::query()->select(['id', 'number', 'status', 'paid_at'])->findOrFail($id);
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
