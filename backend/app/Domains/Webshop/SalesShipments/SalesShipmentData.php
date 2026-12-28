<?php

namespace App\Domains\Webshop\SalesShipments;

use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use App\Domains\Quotes\Quote;
use App\Domains\Settings\Modules;
use App\Domains\Suppliers\Supplier;
use App\Domains\Webshop\Orders\WebOrder;

/**
 * Turns a sales shipment into the explicit fields the API returns (Melding: TAK-0034). The `internal` block (freight and
 * margin) only exists in these staff routes and never in what a customer or the shop gets.
 */
final class SalesShipmentData
{
    /**
     * @return array<string, mixed>
     */
    public function detail(SalesShipment $shipment): array
    {
        $orders = TransportOrder::query()->where('sales_shipment_id', $shipment->id)->orderBy('number')->get();
        $carriers = Supplier::query()->whereIn('id', $orders->pluck('supplier_id')->all())->pluck('name', 'id');
        $mails = SalesShipmentMailLog::query()->where('sales_shipment_id', $shipment->id)->orderBy('created_at')->get();
        $sent = [];
        foreach ($mails as $log) {
            $sent[$log->moment] = $log->created_at?->toIso8601String();
        }

        $detail = [
            ...$this->summary($shipment),
            'customer_mails' => array_map(static fn (string $moment): array => [
                'moment' => $moment,
                'enabled' => match ($moment) {
                    'ingepland' => $shipment->mail_planned, 'onderweg' => $shipment->mail_underway,
                    'datum_gewijzigd' => $shipment->mail_rescheduled, default => $shipment->mail_delivered,
                },
                'sent_at' => $sent[$moment] ?? null,
            ], SalesShipment::MOMENTS),
            'transport_orders' => $orders->map(static fn (TransportOrder $order): array => [
                'id' => $order->id, 'number' => $order->number, 'kind' => $order->kind, 'status' => $order->status,
                'supplier_id' => $order->supplier_id, 'supplier_name' => $carriers[$order->supplier_id] ?? '',
                'service' => $order->service, 'amount_cents' => $order->amount_cents, 'invoiced_cents' => $order->invoiced_cents,
                'pickup_location' => $order->pickup_location, 'pickup_times' => $order->pickup_times,
                'delivery_to' => $order->delivery_to, 'delivery_times' => $order->delivery_times, 'notes' => $order->notes,
                'mail_sent_at' => $order->mail_sent_at?->toIso8601String(), 'mail_sent_to' => $order->mail_sent_to, 'mail_error' => $order->mail_error,
                'carrier_booked' => $order->bookedAtCarrier(),
                'carrier_cancellable' => $order->cancellableAtCarrier(),
            ])->all(),
        ];
        // Revenue and margin after freight: only with the right and the module Nacalculatie (like the quote margin).
        if ($this->mayShowInternal()) {
            $detail['internal'] = $this->internal($shipment);
        }

        return $detail;
    }

    /**
     * Whether the signed-in user may see freight, revenue and margin: right `gegevens.nacalculatie` and the module on.
     */
    private function mayShowInternal(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->hasRight('gegevens.nacalculatie') && app(Modules::class)->isOn('nacalculatie');
    }

    /**
     * The rows of a list in two queries for the orders and quotes they belong to.
     *
     * @param  iterable<SalesShipment>  $shipments
     * @return list<array<string, mixed>>
     */
    public function summaries(iterable $shipments): array
    {
        $list = [...$shipments];
        $orders = WebOrder::query()->select(['id', 'number', 'name'])->whereIn('id', array_filter(array_map(static fn (SalesShipment $row): ?string => $row->web_order_id, $list)))->get()->keyBy('id');
        $quotes = Quote::query()->select(['id', 'number', 'customer_name'])->whereIn('id', array_filter(array_map(static fn (SalesShipment $row): ?string => $row->quote_id, $list)))->get()->keyBy('id');

        return array_values(array_map(fn (SalesShipment $row): array => $this->summary($row, $row->web_order_id === null ? null : $orders->get($row->web_order_id), $row->quote_id === null ? null : $quotes->get($row->quote_id)), $list));
    }

    /**
     * The fields of a list row, with what the shipment belongs to (looked up unless the caller preloaded them).
     *
     * @return array<string, mixed>
     */
    public function summary(SalesShipment $shipment, ?WebOrder $order = null, ?Quote $quote = null): array
    {
        $order ??= $shipment->web_order_id === null ? null : WebOrder::query()->select(['id', 'number', 'name'])->find($shipment->web_order_id);
        $quote ??= $shipment->quote_id === null ? null : Quote::query()->select(['id', 'number', 'customer_name'])->find($shipment->quote_id);
        $orderNumber = $order instanceof WebOrder ? $order->number : null;
        $quoteNumber = $quote instanceof Quote ? $quote->number : null;
        $customerName = $order instanceof WebOrder ? $order->name : ($quote instanceof Quote ? $quote->customer_name : '');

        return [
            'id' => $shipment->id, 'number' => $shipment->number, 'status' => $shipment->status, 'transport_mode' => $shipment->transport_mode,
            'web_order_id' => $shipment->web_order_id, 'order_number' => $orderNumber, 'quote_id' => $shipment->quote_id, 'quote_number' => $quoteNumber,
            'customer_name' => $customerName,
            'pickup_address' => $shipment->pickup_address, 'delivery_address' => $shipment->delivery_address,
            'contact_name' => $shipment->contact_name, 'contact_phone' => $shipment->contact_phone, 'delivery_times' => $shipment->delivery_times,
            'unload_tail_lift' => $shipment->unload_tail_lift, 'unload_crane' => $shipment->unload_crane, 'unload_forklift' => $shipment->unload_forklift,
            'size_weight' => $shipment->size_weight, 'planned_on' => $shipment->planned_on?->toDateString(),
            'window_from' => $shipment->window_from, 'window_to' => $shipment->window_to, 'tracking_url' => $shipment->tracking_url,
            'mail_planned' => $shipment->mail_planned, 'mail_underway' => $shipment->mail_underway,
            'mail_rescheduled' => $shipment->mail_rescheduled, 'mail_delivered' => $shipment->mail_delivered,
            'delivered_at' => $shipment->delivered_at?->toIso8601String(), 'notes' => $shipment->notes,
        ];
    }

    /**
     * Freight of this shipment and of everything on the same order, against the order's revenue (excl. VAT). A price
     * request counts once the carrier's price is entered, and stops counting when another carrier was chosen.
     *
     * @return array{freight_cents: int, order_freight_cents: int, revenue_excl_cents: int|null, after_freight_cents: int|null, after_freight_pct: float|null}
     */
    public function internal(SalesShipment $shipment): array
    {
        $own = $this->freight([$shipment->id]);
        $siblings = SalesShipment::query()->select(['id'])
            ->where(fn ($query) => $shipment->web_order_id !== null ? $query->where('web_order_id', $shipment->web_order_id) : $query->where('quote_id', $shipment->quote_id))
            ->pluck('id');
        $siblingIds = [];
        foreach ($siblings as $siblingId) {
            if (is_string($siblingId)) {
                $siblingIds[] = $siblingId;
            }
        }
        $all = $this->freight($siblingIds);
        $revenue = $shipment->web_order_id !== null
            ? WebOrder::query()->whereKey($shipment->web_order_id)->value('excl_cents')
            : Quote::query()->whereKey($shipment->quote_id)->value('excl_cents');
        $revenue = is_numeric($revenue) ? (int) $revenue : null;

        return [
            'freight_cents' => $own, 'order_freight_cents' => $all, 'revenue_excl_cents' => $revenue,
            'after_freight_cents' => $revenue === null ? null : $revenue - $all,
            'after_freight_pct' => $revenue === null || $revenue <= 0 ? null : round(($revenue - $all) / $revenue * 100, 1),
        ];
    }

    /**
     * @param  list<string>  $shipmentIds
     */
    private function freight(array $shipmentIds): int
    {
        $total = 0;
        foreach (TransportOrder::query()->whereIn('sales_shipment_id', $shipmentIds)->get() as $order) {
            if ($order->countsAsCost()) {
                $total += $order->costCents();
            }
        }

        return $total;
    }
}
