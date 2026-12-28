<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Invoices\Invoice;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\Debtor;
use App\Domains\Quotes\Quote;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * The answer of the customer card routes: the customer, its debtor (only with the right `facturen`) and whether the
 * visitor may change the administrator-only parts.
 */
final class CustomerCard
{
    /** The orders on the card; the list Bestellingen has them all. */
    private const int LATEST_ORDERS = 10;

    /**
     * @return array{customer: array<string, mixed>, debtor: array{id: string, number: int}|null, may_manage: bool}
     */
    public static function of(Request $request, Customer $customer): array
    {
        $user = $request->user();
        $debtor = null;
        if ($user instanceof User && $user->hasRight('facturen.inzien')) {
            $row = Debtor::query()->select(['id', 'number'])->where('customer_id', $customer->id)->first();
            $debtor = $row === null ? null : ['id' => $row->id, 'number' => $row->number];
        }

        return [
            'customer' => CustomerData::from($customer),
            'debtor' => $debtor,
            'may_manage' => AdminOnly::may($request),
        ];
    }

    /**
     * The documents of the customer for the card (Melding: TAK-0104), each part only for a user with its right:
     * quotes (`offertes`; without `offertes.alle` only the own ones), the latest sales orders (`verkooporders`, Melding:
     * TAK-0545), work orders (`werkorders`) and invoices (`facturen`). At most 100 newest rows each, 10 for the orders; a part without the right is not in the answer at all.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public static function documents(Request $request, Customer $customer): array
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return [];
        }
        $documents = [];
        if ($user->hasRight('offertes.inzien')) {
            $query = Quote::query()->alive()->whereNull('archived_at')->where('customer_id', $customer->id);
            if (! $user->hasRight('offertes.alle')) {
                $query->where('owner_id', $user->id);
            }
            $documents['quotes'] = [];
            foreach ($query->select(['id', 'number', 'status', 'title', 'total_cents', 'quote_date'])->orderByDesc('quote_date')->orderByDesc('number')->limit(100)->get() as $quote) {
                $documents['quotes'][] = ['id' => $quote->id, 'number' => $quote->number, 'status' => $quote->status, 'status_label' => Quote::STATUSES[$quote->status] ?? $quote->status, 'title' => $quote->title, 'total_cents' => $quote->total_cents, 'date' => $quote->quote_date->toDateString()];
            }
        }
        if ($user->hasRight('verkooporders.inzien')) {
            $documents['orders'] = [];
            $rows = WebOrder::query()->whereNull('archived_at')->where('customer_id', $customer->id)
                ->select(['id', 'number', 'status', 'total_incl_cents', 'created_at'])->orderByDesc('created_at')->orderByDesc('number')->limit(self::LATEST_ORDERS)->get();
            foreach ($rows as $order) {
                $documents['orders'][] = ['id' => $order->id, 'number' => $order->number, 'status' => $order->status, 'status_label' => WebOrder::STATUS_LABELS[$order->status] ?? $order->status, 'total_incl_cents' => $order->total_incl_cents, 'created_at' => $order->created_at?->toIso8601ZuluString()];
            }
        }
        if ($user->hasRight('werkorders.inzien')) {
            $documents['work_orders'] = [];
            $rows = WorkOrder::query()->whereNull('deleted_at')->where('customer_id', $customer->id)
                ->select(['id', 'number', 'status', 'title', 'planned_date'])->orderByDesc('created_at')->limit(100)->get();
            foreach ($rows as $workOrder) {
                $documents['work_orders'][] = ['id' => $workOrder->id, 'number' => $workOrder->number, 'status' => $workOrder->status, 'status_label' => WorkOrder::STATUSES[$workOrder->status] ?? $workOrder->status, 'title' => $workOrder->title, 'planned_date' => $workOrder->planned_date?->toDateString()];
            }
        }
        if ($user->hasRight('facturen.inzien')) {
            $documents['invoices'] = [];
            $rows = Invoice::query()->where('customer_id', $customer->id)
                ->select(['id', 'number', 'status', 'kind', 'total_cents', 'invoice_date', 'due_date'])->orderByDesc('invoice_date')->orderByDesc('created_at')->limit(100)->get();
            foreach ($rows as $invoice) {
                $documents['invoices'][] = [
                    'id' => $invoice->id, 'number' => $invoice->number, 'status' => $invoice->status, 'status_label' => Invoice::STATUSES[$invoice->status] ?? $invoice->status, 'kind' => $invoice->kind, 'total_cents' => $invoice->total_cents,
                    'invoice_date' => $invoice->invoice_date->toDateString(), 'due_date' => $invoice->due_date->toDateString(),
                ];
            }
        }

        return $documents;
    }
}
