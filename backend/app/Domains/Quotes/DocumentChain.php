<?php

namespace App\Domains\Quotes;

use App\Domains\Invoices\Invoice;
use App\Domains\Quotes\Http\QuoteAccess;
use App\Domains\Quotes\Terms\QuoteTermsFiles;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\SalesShipments\SalesShipment;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;

/**
 * The chain of documents around a sale (TAK-0144): quote, sales orders, work orders, invoices (deposit, additional and
 * credit invoices included) and shipments, starting from any one of them. The quote is the root; without a quote the
 * order is. Every document only shows for a user with the right of its screen (a quote of someone else only with
 * `offertes.alle`), so the chain never reveals what the user may not open. Read-only, a fixed number of queries.
 *
 * @phpstan-type ChainItem array{kind: string, id: string, number: string, status: string, label: string}
 */
final class DocumentChain
{
    public const array KINDS = ['quote', 'order', 'work_order', 'invoice', 'shipment'];

    /** The rights that open the screen of each kind; one of them is enough. */
    public const array RIGHTS = [
        'quote' => ['offertes.inzien'],
        'order' => ['verkooporders.inzien'],
        'work_order' => ['werkorders.inzien'],
        'invoice' => ['facturen.inzien'],
        'shipment' => ['verkooporders.inzien', 'inkoop.inzien'],
    ];

    private const int LIMIT = 50;

    /** Whether the user may open the screen of this kind of document. */
    public static function mayOpen(User $user, string $kind): bool
    {
        return array_any(self::RIGHTS[$kind] ?? [], $user->hasRight(...));
    }

    /**
     * The general terms the customer accepted with the quote behind this document (ADR 0175): which version and when. The
     * file itself opens with the right for quotes. Only after `of` found the document.
     *
     * @return array{id: string|null, version: int, name: string, accepted_at: string|null}|null
     */
    public function acceptedTerms(string $kind, string $id, User $user): ?array
    {
        $quoteId = $this->start($kind, $id, $user)[0] ?? null;
        $quote = $quoteId === null ? null : Quote::query()->select(['id', 'acceptance'])->whereKey($quoteId)->whereNull('deleted_at')->first();
        $terms = $quote === null ? null : QuoteTermsFiles::accepted($quote);
        if ($quote === null || $terms === null) {
            return null;
        }
        $at = $quote->acceptance['at'] ?? null;

        return ['id' => self::mayOpen($user, 'quote') ? $terms['id'] : null, 'version' => $terms['version'], 'name' => $terms['name'], 'accepted_at' => is_string($at) ? $at : null];
    }

    /**
     * The chain of the document, or null when it does not exist in this organization (or is a quote the user may not
     * see).
     *
     * @return list<ChainItem>|null
     */
    public function of(string $kind, string $id, User $user): ?array
    {
        $start = $this->start($kind, $id, $user);
        if ($start === null) {
            return null;
        }
        [$quoteId, $orderIds, $workOrderIds] = $start;
        if ($quoteId !== null) {
            $orderIds = array_values(array_unique([...$orderIds, ...self::ids(WebOrder::query()->where('quote_id', $quoteId)->limit(self::LIMIT)->pluck('id')->all())]));
            $workOrderIds = array_values(array_unique([...$workOrderIds, ...self::ids(WorkOrder::query()->where('quote_id', $quoteId)->whereNull('deleted_at')->limit(self::LIMIT)->pluck('id')->all())]));
        }
        // A work order made from an order (ADR 0170) links both ways, also without a quote.
        if ($orderIds !== []) {
            $workOrderIds = array_values(array_unique([...$workOrderIds, ...self::ids(WorkOrder::query()->whereIn('web_order_id', $orderIds)->whereNull('deleted_at')->limit(self::LIMIT)->pluck('id')->all())]));
        }
        $items = [];
        if ($quoteId !== null && self::mayOpen($user, 'quote')) {
            $quote = Quote::query()->select(['id', 'number', 'status', 'owner_id'])->whereKey($quoteId)->whereNull('deleted_at')->first();
            if ($quote !== null && (QuoteAccess::seesAll($user) || $quote->owner_id === $user->id)) {
                $items[] = ['kind' => 'quote', 'id' => $quote->id, 'number' => $quote->number, 'status' => $quote->status, 'label' => 'Offerte'];
            }
        }
        if ($orderIds !== [] && self::mayOpen($user, 'order')) {
            foreach (WebOrder::query()->select(['id', 'number', 'status', 'created_at'])->whereIn('id', $orderIds)->orderBy('created_at')->get() as $order) {
                $items[] = ['kind' => 'order', 'id' => $order->id, 'number' => $order->number, 'status' => $order->status, 'label' => 'Verkooporder'];
            }
        }
        if ($workOrderIds !== [] && self::mayOpen($user, 'work_order')) {
            foreach (WorkOrder::query()->select(['id', 'number', 'status', 'created_at'])->whereIn('id', $workOrderIds)->whereNull('deleted_at')->orderBy('created_at')->get() as $workOrder) {
                $items[] = ['kind' => 'work_order', 'id' => $workOrder->id, 'number' => $workOrder->number, 'status' => $workOrder->status, 'label' => 'Werkorder'];
            }
        }
        if (self::mayOpen($user, 'invoice') && ($quoteId !== null || $orderIds !== [] || $workOrderIds !== [])) {
            $invoices = Invoice::query()->select(['id', 'number', 'status', 'kind', 'deposit', 'web_order_change_id', 'created_at'])
                ->where(static function ($query) use ($quoteId, $orderIds, $workOrderIds): void {
                    $query->whereRaw('false');
                    if ($quoteId !== null) {
                        $query->orWhere('quote_id', $quoteId);
                    }
                    if ($orderIds !== []) {
                        $query->orWhereIn('web_order_id', $orderIds);
                    }
                    if ($workOrderIds !== []) {
                        $query->orWhereIn('work_order_id', $workOrderIds);
                    }
                })->orderBy('created_at')->limit(self::LIMIT)->get();
            foreach ($invoices as $invoice) {
                $label = match (true) {
                    $invoice->kind === Invoice::CREDIT => 'Creditfactuur',
                    isset($invoice->deposit['instalment_id']) => 'Termijnfactuur',
                    $invoice->deposit !== null => 'Aanbetalingsfactuur',
                    $invoice->web_order_change_id !== null => 'Bijfactuur',
                    default => 'Factuur',
                };
                $items[] = ['kind' => 'invoice', 'id' => $invoice->id, 'number' => $invoice->number ?? 'concept', 'status' => $invoice->status, 'label' => $label];
            }
        }
        if (self::mayOpen($user, 'shipment') && ($quoteId !== null || $orderIds !== [])) {
            $shipments = SalesShipment::query()->select(['id', 'number', 'status', 'created_at'])
                ->where(static function ($query) use ($quoteId, $orderIds): void {
                    $query->whereRaw('false');
                    if ($quoteId !== null) {
                        $query->orWhere('quote_id', $quoteId);
                    }
                    if ($orderIds !== []) {
                        $query->orWhereIn('web_order_id', $orderIds);
                    }
                })->orderBy('created_at')->limit(self::LIMIT)->get();
            foreach ($shipments as $shipment) {
                $items[] = ['kind' => 'shipment', 'id' => $shipment->id, 'number' => $shipment->number, 'status' => $shipment->status, 'label' => 'Zending'];
            }
        }

        return $items;
    }

    /**
     * The quote, orders and work orders the document itself points at.
     *
     * @return array{0: string|null, 1: list<string>, 2: list<string>}|null
     */
    private function start(string $kind, string $id, User $user): ?array
    {
        switch ($kind) {
            case 'quote':
                $quote = Quote::query()->select(['id', 'owner_id'])->whereKey($id)->whereNull('deleted_at')->first();

                return $quote === null || (! QuoteAccess::seesAll($user) && $quote->owner_id !== $user->id) ? null : [$quote->id, [], []];
            case 'order':
                $order = WebOrder::query()->select(['id', 'quote_id'])->whereKey($id)->first();

                return $order === null ? null : [$order->quote_id, [$order->id], []];
            case 'work_order':
                $workOrder = WorkOrder::query()->select(['id', 'quote_id', 'web_order_id'])->whereKey($id)->whereNull('deleted_at')->first();

                return $workOrder === null ? null : [$workOrder->quote_id, $workOrder->web_order_id === null ? [] : [$workOrder->web_order_id], [$workOrder->id]];
            case 'invoice':
                $invoice = Invoice::query()->select(['id', 'quote_id', 'web_order_id', 'work_order_id'])->whereKey($id)->first();
                if ($invoice === null) {
                    return null;
                }
                $workOrder = $invoice->work_order_id === null ? null : WorkOrder::query()->select(['id', 'quote_id', 'web_order_id'])->whereKey($invoice->work_order_id)->first();
                $quoteId = $invoice->quote_id
                    ?? ($invoice->web_order_id === null ? null : WebOrder::query()->whereKey($invoice->web_order_id)->value('quote_id'))
                    ?? $workOrder?->quote_id;

                return [is_string($quoteId) ? $quoteId : null, self::ids([$invoice->web_order_id ?? $workOrder?->web_order_id]), $invoice->work_order_id === null ? [] : [$invoice->work_order_id]];
            default:
                $shipment = SalesShipment::query()->select(['id', 'quote_id', 'web_order_id'])->whereKey($id)->first();
                if ($shipment === null) {
                    return null;
                }
                $quoteId = $shipment->quote_id ?? ($shipment->web_order_id === null ? null : WebOrder::query()->whereKey($shipment->web_order_id)->value('quote_id'));

                return [is_string($quoteId) ? $quoteId : null, $shipment->web_order_id === null ? [] : [$shipment->web_order_id], []];
        }
    }

    /**
     * The string ids of a plucked list.
     *
     * @param  array<mixed>  $values
     * @return list<string>
     */
    private static function ids(array $values): array
    {
        return array_values(array_filter($values, is_string(...)));
    }
}
