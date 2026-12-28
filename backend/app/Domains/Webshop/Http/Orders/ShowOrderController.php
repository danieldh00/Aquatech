<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Orderpick\Shipments;
use App\Domains\Webshop\Orders\OrderAmountDue;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderEditor;
use App\Domains\Webshop\Orders\OrderPayments;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderPayment;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderBook;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * One webshop order in the app, with its lines and payment attempts (never the payment page address).
 */
final class ShowOrderController
{
    public function __invoke(string $order): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'not_found'], 404);
        }
        $payments = WebOrderPayment::query()
            ->select(['provider_id', 'status', 'amount_cents', 'created_at'])
            ->where('web_order_id', $found->id)
            ->orderBy('created_at')
            ->get()
            ->map(fn (WebOrderPayment $payment) => [
                'provider_id' => $payment->provider_id,
                'status' => $payment->status,
                'amount_cents' => $payment->amount_cents,
                'created_at' => $payment->created_at?->toIso8601String(),
            ])
            ->values();

        // What staff entered by hand (TAK-0040): only here, never in OrderData::full, which the shop also shows to the customer.
        $entry = WebOrder::query()->select(['customer_reference', 'contact_person', 'desired_on', 'internal_note', 'source_message'])->whereKey($found->id)->first();

        $quoteId = $found->getAttributes()['quote_id'] ?? null;
        $quote = is_string($quoteId) ? DB::table('quotes')->select(['id', 'number'])->where('tenant_id', app(Tenancy::class)->id())->where('id', $quoteId)->first() : null;

        $workOrder = app(WorkOrderBook::class)->shownWithOrder($found->id, is_string($quoteId) ? $quoteId : null);

        // Changing the order afterwards (TAK-0041): whether lines can still be changed (picking not started) or only added.
        $tenant = app(Tenancy::class)->id();
        $editing = WebOrder::query()->select(['status', 'packing_slip_printed_at', 'picking_started_at', 'picking_started_by', 'picked_at', 'customer_edit_allowed', 'pay_status'])->whereKey($found->id)->first();
        $hasShipments = DB::table('web_order_shipments')->where('tenant_id', $tenant)->where('web_order_id', $found->id)->exists();
        // The time has whole seconds; the id (uuid7) keeps changes within one second in order.
        $changes = DB::table('web_order_changes')->select(['actor_kind', 'actor_name', 'summary', 'total_before_cents', 'total_after_cents', 'created_at'])
            ->where('tenant_id', $tenant)->where('web_order_id', $found->id)->orderByDesc('created_at')->orderByDesc('id')->limit(50)->get()
            ->map(static fn (object $row): array => [
                'by' => $row->actor_kind,
                'name' => is_string($row->actor_name) ? $row->actor_name : '',
                'summary' => json_decode(is_string($row->summary) ? $row->summary : '[]', true),
                'total_before_cents' => $row->total_before_cents,
                'total_after_cents' => $row->total_after_cents,
                'at' => Carbon::parse(is_string($row->created_at) ? $row->created_at : null)->toIso8601String(),
            ])->all();

        /** @var object{accepted_at: string, number: int}|null $terms */
        $terms = DB::table('web_orders')->join('shop_terms_versions', 'shop_terms_versions.id', '=', 'web_orders.terms_version_id')
            ->where('web_orders.tenant_id', $tenant)->where('web_orders.id', $found->id)->whereNotNull('web_orders.terms_accepted_at')
            ->first(['web_orders.terms_accepted_at as accepted_at', 'shop_terms_versions.number']);
        $pickerId = $editing?->picking_started_by;
        // After a partial shipment the rest is not being picked yet (Melding: TAK-0530).
        $rest = $editing?->status === WebOrder::NEW && Shipments::roundShipped($found->id, $editing->picking_started_at);
        $pickerName = $pickerId === null ? null : User::query()->whereKey($pickerId)->value('name');

        return new JsonResponse([
            // Picking status for the pill on the order screen (TAK-0042).
            'picking' => [
                'status' => $rest ? 'none' : ($editing?->picked_at !== null ? 'picked' : ($editing?->picking_started_at !== null ? 'in_picking' : 'none')),
                'started_at' => $editing?->picking_started_at?->toIso8601String(),
                'started_by' => is_string($pickerName) ? $pickerName : null,
                'picked_at' => $editing?->picked_at?->toIso8601String(),
            ],
            'edit' => [
                'open' => $editing !== null && in_array($editing->status, [WebOrder::NEW, WebOrder::SHIPPED], true),
                'paid' => $editing !== null && $editing->pay_status === WebOrder::PAY_PAID,
                'full' => $editing !== null && OrderEditor::fullyEditable($editing, $hasShipments),
                'customer_allowed' => $editing->customer_edit_allowed ?? true,
                'changes' => $changes,
            ],
            'order' => OrderData::full($found, $found->lines),
            'payments' => $payments,
            // Paying up front (Melding: TAK-0371): what is due, and who registered the bank payment.
            'prepayment' => ! $found->isPrepaidSale() ? null : [
                'due_cents' => app(OrderAmountDue::class)->cents($found),
                // Paid by the deposit of the quote alone: cancelling needs no refund (Melding: TAK-0449).
                'covered' => app(OrderPayments::class)->coveredByDeposit($found),
                'registered_by' => $found->payment_registered_by === null ? null : User::query()->whereKey($found->payment_registered_by)->value('name'),
            ],
            // What the customer agreed to at the checkout (Melding: TAK-0372); the texts are at orders/{order}/terms.
            'terms' => $terms === null ? null : ['accepted_at' => Carbon::parse($terms->accepted_at)->toIso8601String(), 'version' => $terms->number],
            'ordered_as_business' => $found->ordered_as_business,
            'quote' => $quote === null ? null : ['id' => $quote->id, 'number' => $quote->number],
            'work_order' => $workOrder === null ? null : ['id' => $workOrder->id, 'number' => $workOrder->number, 'cancelled' => $workOrder->status === WorkOrder::CANCELLED],
            'entry' => [
                'customer_reference' => $entry?->customer_reference,
                'contact_person' => $entry?->contact_person,
                'desired_on' => $entry?->desired_on,
                'internal_note' => $entry?->internal_note,
                'source_message' => $entry?->source_message,
            ],
        ]);
    }
}
