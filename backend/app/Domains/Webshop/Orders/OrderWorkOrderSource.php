<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\WebOrderInvoicer;
use App\Domains\Orderpick\BackorderEntry;
use App\Domains\Orderpick\Shipment;
use App\Domains\Webshop\SalesShipments\SalesShipment;
use App\Domains\WorkOrders\OrderSource;
use App\Domains\WorkOrders\WorkOrder;
use Illuminate\Database\Eloquent\Builder;

/**
 * What Werkorders reads from and changes on a sales order (ADR 0170). An order that hands its material over gets the
 * status `werkorder`: picking, shipping, invoicing, editing and cancelling all ask for `nieuw`, so none of them can use the
 * same material again. Runs inside the transaction of the work order.
 */
final class OrderWorkOrderSource implements OrderSource
{
    public function __construct(
        private readonly OrderStock $stock,
        private readonly WebOrderInvoicer $invoicer,
        private readonly ArticleDirectory $articles,
    ) {}

    public function plannable(string $search, int $limit): array
    {
        $orders = WebOrder::query()->select(['id', 'number', 'name', 'address', 'created_at'])->where('status', WebOrder::NEW)
            ->whereNotIn('id', WorkOrder::live()->select('web_order_id')->whereNotNull('web_order_id'));
        foreach (array_slice(preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5) as $word) {
            $pattern = '%'.addcslashes($word, '%_\\').'%';
            $orders->where(static fn (Builder $query): Builder => $query->whereLike('number', $pattern)->orWhereLike('name', $pattern)->orWhereLike('address->company', $pattern));
        }

        return array_values($orders->orderByDesc('created_at')->limit($limit)->get()->map(static fn (WebOrder $order): array => [
            'id' => $order->id, 'number' => $order->number, 'title' => '', 'customer_name' => trim($order->address['company'] ?? '') !== '' ? trim($order->address['company']) : $order->name,
            'date' => $order->created_at?->timezone('Europe/Amsterdam')->toDateString(),
        ])->all());
    }

    public function forWorkOrder(string $orderId): ?array
    {
        $order = $this->locked($orderId);
        if ($order === null || $order->status === WebOrder::CANCELLED) {
            return null;
        }
        $address = $order->address;
        $company = trim($address['company'] ?? '');
        $contact = trim($address['name'] ?? '') !== '' ? trim($address['name']) : $order->name;
        $lines = WebOrderLine::query()->select(WebOrderLine::COLUMNS)->where('web_order_id', $order->id)->orderBy('position')->get();
        $articles = $this->articles->byIds(array_values(array_filter($lines->pluck('article_id')->all(), is_string(...))));
        $rows = [];
        foreach ($lines as $line) {
            $article = $line->article_id === null ? null : ($articles[$line->article_id] ?? null);
            $rows[] = [
                'article_id' => $article['id'] ?? null, 'code' => mb_substr($article['code'] ?? $line->code, 0, 40), 'description' => $line->name,
                // Stock counts in the base unit of the article: a box of 12 is 12 pieces on the work order.
                'quantity_hundredths' => $line->qty * ($article === null ? 1 : $line->stock_per) * 100, 'unit' => mb_substr($article['unit'] ?? $line->unit, 0, 12),
            ];
        }

        return [
            'id' => $order->id, 'number' => $order->number, 'customer_id' => $order->customer_id, 'quote_id' => $order->quote_id, 'note' => (string) $order->note,
            'customer' => [
                'name' => $company !== '' ? $company : $contact, 'contact' => $company !== '' ? $contact : null,
                'address' => WebOrderInvoicer::addressText($address), 'email' => $order->email, 'phone' => $order->phone,
            ],
            'movable' => $this->movable($order), 'lines' => $rows,
        ];
    }

    public function handOver(string $orderId): bool
    {
        $order = $this->locked($orderId);
        if ($order === null || ! $this->movable($order)) {
            return false;
        }
        $this->stock->release($order);
        $order->forceFill(['status' => WebOrder::WORK_ORDER])->save();

        return true;
    }

    public function handedOver(string $orderId): bool
    {
        return $this->locked($orderId)?->status === WebOrder::WORK_ORDER;
    }

    public function takeBack(string $orderId): void
    {
        $order = $this->locked($orderId);
        if ($order === null || $order->status !== WebOrder::WORK_ORDER) {
            return;
        }
        $order->forceFill(['status' => WebOrder::NEW, 'reservation_released_at' => null, 'archived_at' => null])->save();
        $this->stock->reserveAvailable($order, OrderReservations::stockLines($order));
    }

    public function delivered(array $workOrders): array
    {
        $orderIds = array_values(array_filter(array_map(static fn (WorkOrder $workOrder): ?string => $workOrder->web_order_id, $workOrders)));
        $quoteIds = array_values(array_filter(array_map(static fn (WorkOrder $workOrder): ?string => $workOrder->quote_id, $workOrders)));
        if ($orderIds === [] && $quoteIds === []) {
            return [];
        }
        $orders = WebOrder::query()->select(['id', 'number', 'quote_id'])->whereIn('status', [WebOrder::NEW, WebOrder::SHIPPED])
            ->where(static fn (Builder $query): Builder => $query->whereIn('id', $orderIds)->orWhereIn('quote_id', $quoteIds))->get();
        if ($orders->isEmpty()) {
            return [];
        }
        $lines = WebOrderLine::query()->select(['web_order_id', 'article_id', 'qty', 'stock_per'])
            ->whereIn('web_order_id', $orders->pluck('id'))->whereNotNull('article_id')->get()->groupBy('web_order_id');
        // A quote line that is not in whole units (2,5 m) has no article on the order: the order booked it off when it was made.
        $fractions = $this->stock->issuedFractions(array_values($orders->map(static fn (WebOrder $order): string => $order->number)->all()));
        $delivered = [];
        foreach ($workOrders as $workOrder) {
            foreach ($orders as $order) {
                if ($order->id !== $workOrder->web_order_id && ($workOrder->quote_id === null || $order->quote_id !== $workOrder->quote_id)) {
                    continue;
                }
                foreach ($lines->get($order->id, []) as $line) {
                    $delivered[$workOrder->id][(string) $line->article_id] = ($delivered[$workOrder->id][(string) $line->article_id] ?? 0) + $line->qty * $line->stock_per * 100;
                }
                foreach ($fractions[$order->number] ?? [] as $articleId => $hundredths) {
                    $delivered[$workOrder->id][$articleId] = ($delivered[$workOrder->id][$articleId] ?? 0) + $hundredths;
                }
            }
        }

        return $delivered;
    }

    public function quotesWithOrder(array $quoteIds): array
    {
        return $quoteIds === [] ? [] : array_values(array_filter(WebOrder::query()->whereIn('quote_id', $quoteIds)->where('status', '!=', WebOrder::CANCELLED)->distinct()->pluck('quote_id')->all(), is_string(...)));
    }

    public function invoiceDraft(string $orderId): ?array
    {
        return $this->invoicer->orderDraft($orderId);
    }

    public function agreed(array $orderIds): array
    {
        return $this->invoicer->agreed($orderIds);
    }

    /**
     * Nothing was done with the order yet: new, on account or a prepaid sales order without a running payment (the work
     * order makes the invoice), unpaid, not printed, picked, shipped, split or invoiced, and
     * not from a quote (its material and price then belong to the quote).
     */
    private function movable(WebOrder $order): bool
    {
        return ($order->payment_method === WebOrder::ON_ACCOUNT || ($order->isPrepaidSale() && ! WebOrderPayment::query()->where('web_order_id', $order->id)->whereIn('status', OrderPayments::RUNNING)->exists()))
            && $order->paid_at === null && $order->quote_id === null
            && OrderEditor::fullyEditable($order, Shipment::query()->where('web_order_id', $order->id)->exists())
            && ! SalesShipment::query()->where('web_order_id', $order->id)->where('status', '!=', SalesShipment::CANCELLED)->exists()
            && ! BackorderEntry::query()->where('web_order_id', $order->id)->exists()
            && ! Invoice::query()->where('web_order_id', $order->id)->where('kind', Invoice::INVOICE)->whereNull('credited_at')->exists();
    }

    private function locked(string $orderId): ?WebOrder
    {
        return WebOrder::query()->select([...WebOrder::COLUMNS, 'packing_slip_printed_at', 'picking_started_at'])->whereKey($orderId)->lockForUpdate()->first();
    }
}
