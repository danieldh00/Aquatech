<?php

namespace App\Domains\Webshop;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\CustomerRecordSource;
use App\Domains\Klanten\PersonData\PersonDataSource;
use App\Domains\Klanten\PersonData\PersonScrub;
use App\Domains\Klanten\PersonData\PersonSheet;
use App\Domains\Orderpick\Shipment;
use App\Domains\Purchasing\Parcels\Parcel;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use App\Domains\Quotes\Quote;
use App\Domains\Webshop\Orders\OrderDraft;
use App\Domains\Webshop\Orders\OrderEditor;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderSlip;
use App\Domains\Webshop\ProjectLists\ProjectList;
use App\Domains\Webshop\Refunds\WebOrderRefund;
use App\Domains\Webshop\Returns\WebReturn;
use App\Domains\Webshop\SalesShipments\SalesShipment;
use App\Domains\Webshop\SalesShipments\SalesShipmentMailLog;
use App\Domains\Webshop\StockAlerts\StockAlert;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What the webshop holds of a customer under the AVG (Melding: TAK-0188): orders (name, contact data, delivery and
 * invoice address, notes), their dropship packing slips and shipping labels, returns, sales shipments (delivery
 * address and contact), project lists, order drafts and stock alerts. Exported, and on erasure anonymised or
 * deleted. Order lines and amounts stay (no personal data; the sales report keeps adding up). An order that has not
 * been shipped or cancelled blocks erasing: it still has to be delivered.
 */
final class WebshopPersonData implements PersonDataSource
{
    private const int EXPORT_LIMIT = 2000;

    public function tables(): array
    {
        return ['web_orders', 'web_order_slips', 'web_order_shipments', 'web_returns', 'web_order_changes', 'web_order_refunds', 'purchase_orders', 'purchase_order_parcels', 'shipment_transport_orders', 'sales_shipments', 'sales_shipment_mails', 'shop_project_lists', 'order_drafts', 'shop_stock_alerts'];
    }

    public function sheets(Customer $customer): array
    {
        $orders = self::orderRows($this->orders($customer));
        $shipments = self::shipmentRows($this->salesShipments($customer));
        $lists = [];
        foreach (ProjectList::query()->where('customer_id', $customer->id)->orderBy('created_at')->limit(self::EXPORT_LIMIT)->get(['id', 'name', 'note', 'status', 'created_at']) as $list) {
            $lists[] = [$list->name, $list->note, $list->status, $list->created_at?->toIso8601String()];
        }
        $alerts = [];
        foreach ($this->alerts($customer)->orderBy('created_at')->limit(self::EXPORT_LIMIT)->get(['id', 'email', 'created_at']) as $alert) {
            $alerts[] = [$alert->email, $alert->created_at->toIso8601String()];
        }

        return [
            new PersonSheet('Webshopbestellingen', ['Nummer', 'Status', 'Besteld op', 'Naam', 'E-mailadres', 'Telefoon', 'Afleveradres', 'Factuuradres', 'Contactpersoon', 'Uw referentie', 'Opmerking', 'E-mail voor bewijs dropshipping', 'Totaal (EUR)', 'Btw-nummer', 'Interne notitie', 'Oorspronkelijk bericht', 'Toelichting bij retouren'], $orders),
            new PersonSheet('Leveringen', ['Nummer', 'Status', 'Afleveradres', 'Contactpersoon', 'Telefoon', 'Gepland op'], $shipments),
            new PersonSheet('Projectlijsten', ['Naam', 'Notitie', 'Status', 'Aangemaakt'], $lists),
            new PersonSheet('Voorraadmeldingen', ['E-mailadres', 'Aangemeld op'], $alerts),
        ];
    }

    public function blockers(Customer $customer): array
    {
        $numbers = PersonScrub::strings($this->orders($customer)->unfinished()->orderBy('number')->pluck('number')->all());

        return $numbers === [] ? [] : ['Webshopbestelling nog niet verzonden of geannuleerd: '.implode(', ', $numbers)];
    }

    public function retainedDebtorIds(Customer $customer): array
    {
        return [];
    }

    public function anonymize(Customer $customer): array
    {
        $counts = self::scrubOrders(fn (): Builder => $this->orders($customer), fn (): Builder => $this->salesShipments($customer));
        $counts['shop_project_lists'] = PersonScrub::count(ProjectList::query()->where('customer_id', $customer->id)->delete());
        $counts['order_drafts'] = PersonScrub::count(OrderDraft::query()->where('customer_id', $customer->id)->delete());
        $counts['shop_stock_alerts'] = PersonScrub::count($this->alerts($customer)->delete());

        return $counts;
    }

    /**
     * The rows of the orders sheet of the access export (also used for guests, Melding: TAK-0334).
     *
     * @param  Builder<WebOrder>  $orders
     * @return list<list<bool|float|int|string|null>>
     */
    public static function orderRows(Builder $orders): array
    {
        $returns = [];
        foreach (WebReturn::query()->whereIn('web_order_id', (clone $orders)->select('id'))->orderBy('created_at')->limit(self::EXPORT_LIMIT)->get(['id', 'web_order_id', 'note', 'decision_note']) as $return) {
            $returns[$return->web_order_id] = array_merge($returns[$return->web_order_id] ?? [], array_filter([$return->note, $return->decision_note], static fn (string $text): bool => $text !== ''));
        }
        $rows = [];
        foreach ($orders->select(['id', 'number', 'status', 'created_at', 'name', 'email', 'phone', 'address', 'billing_address', 'contact_person', 'customer_reference', 'note', 'dropship_proof_email', 'total_incl_cents', 'vat_number', 'internal_note', 'source_message'])
            ->orderBy('created_at')->limit(self::EXPORT_LIMIT)->get() as $order) {
            $rows[] = [
                $order->number, $order->status, $order->created_at?->toIso8601String(), $order->name, $order->email, $order->phone,
                self::addressText($order->address), self::addressText($order->billing_address), $order->contact_person, $order->customer_reference,
                $order->note, $order->dropship_proof_email, $order->total_incl_cents / 100,
                $order->vat_number, $order->internal_note, $order->source_message, implode("\n", $returns[$order->id] ?? []),
            ];
        }

        return $rows;
    }

    /**
     * @param  Builder<SalesShipment>  $shipments
     * @return list<list<bool|float|int|string|null>>
     */
    public static function shipmentRows(Builder $shipments): array
    {
        $rows = [];
        foreach ($shipments->orderBy('created_at')->limit(self::EXPORT_LIMIT)
            ->get(['id', 'number', 'status', 'delivery_address', 'contact_name', 'contact_phone', 'planned_on']) as $shipment) {
            $rows[] = [$shipment->number, $shipment->status, $shipment->delivery_address, $shipment->contact_name, $shipment->contact_phone, $shipment->planned_on?->toDateString()];
        }

        return $rows;
    }

    /**
     * Anonymises the orders, their packing slips, labels, returns, changes and sales shipments, and the purchase and transport orders
     * that carry the delivery address of the order (shared by customers and guests).
     * Order lines and amounts stay; no personal data in them.
     *
     * @param  \Closure(): Builder<WebOrder>  $orders
     * @param  \Closure(): Builder<SalesShipment>  $shipments
     * @return array<string, int>
     */
    public static function scrubOrders(\Closure $orders, \Closure $shipments): array
    {
        $orderIds = $orders()->select('id');
        $counts = [
            'web_order_slips' => PersonScrub::count(WebOrderSlip::query()->whereIn('web_order_id', $orderIds)->delete()),
            'web_order_labels' => Shipment::query()->whereIn('web_order_id', $orderIds)->whereNotNull('label_pdf')->update(['label_pdf' => null]),
            'web_returns' => WebReturn::query()->whereIn('web_order_id', $orderIds)->update(['note' => '', 'decision_note' => '', 'updated_at' => now()]),
            'web_order_refunds' => WebOrderRefund::query()->whereIn('web_order_id', $orderIds)->where('note', '!=', '')->update(['note' => '', 'updated_at' => now()]),
            // Who of the staff changed an order stays; the customer's own name goes.
            'web_order_changes' => DB::table('web_order_changes')->where('tenant_id', app(Tenancy::class)->id())->whereIn('web_order_id', $orderIds->toBase())
                ->where('actor_kind', OrderEditor::CUSTOMER)->update(['actor_name' => CustomerRecordSource::ANONYMOUS_NAME, 'updated_at' => now()]),
            // Delivered straight to the customer: the purchase order holds the address. Our own warehouse stays.
            'purchase_orders' => PurchaseOrder::query()->whereIn('web_order_id', $orderIds)->whereNotNull('delivery_to')->where('delivery_kind', '!=', PurchaseOrder::TO_WAREHOUSE)
                ->update(['delivery_to' => null, 'notes' => '', 'updated_at' => now()]),
            // A link of a carrier can hold the postcode of the customer.
            'purchase_order_parcels' => Parcel::query()->whereIn('order_id', PurchaseOrder::query()->select('id')->whereIn('web_order_id', $orderIds))->where('url', '!=', '')->update(['url' => '', 'updated_at' => now()]),
            'shipment_transport_orders' => TransportOrder::query()->whereIn('sales_shipment_id', $shipments()->select('id'))
                ->update(['delivery_to' => '', 'delivery_times' => '', 'notes' => '', 'carrier_label' => null, 'carrier_status_text' => '', 'updated_at' => now()]),
            'sales_shipment_mails' => SalesShipmentMailLog::query()->whereIn('sales_shipment_id', $shipments()->select('id'))->update(['sent_to' => '']),
            'sales_shipments' => $shipments()->update([
                'delivery_address' => '', 'contact_name' => '', 'contact_phone' => '', 'delivery_times' => '', 'notes' => '', 'updated_at' => now(),
            ]),
            'web_orders' => 0,
        ];
        foreach ($orders()->select(['id', 'address', 'billing_address', 'vat_check', 'dropshipping'])->get() as $order) {
            $check = $order->vat_check;
            if (is_array($check)) {
                $check['name'] = null;
            }
            $order->forceFill([
                'name' => CustomerRecordSource::ANONYMOUS_NAME, 'email' => PersonScrub::EMAIL, 'phone' => null,
                'address' => PersonScrub::address($order->address),
                'billing_address' => $order->billing_address === null ? null : PersonScrub::address($order->billing_address),
                'contact_person' => null, 'customer_reference' => null, 'note' => null, 'internal_note' => null, 'source_message' => null, 'vat_number' => null,
                'dropship_proof_email' => $order->dropshipping ? PersonScrub::EMAIL : null, 'vat_check' => $check, 'guest_token_hash' => null, 'guest_token_sealed' => null,
            ])->save();
            $counts['web_orders']++;
        }

        return $counts;
    }

    /**
     * Every order of the customer, also archived ones.
     *
     * @return Builder<WebOrder>
     */
    private function orders(Customer $customer): Builder
    {
        return WebOrder::query()->where('customer_id', $customer->id);
    }

    /**
     * Sales shipments of the customer's orders and quotes.
     *
     * @return Builder<SalesShipment>
     */
    private function salesShipments(Customer $customer): Builder
    {
        return SalesShipment::query()->where(function (Builder $query) use ($customer): void {
            $query->whereIn('web_order_id', $this->orders($customer)->select('id'))
                ->orWhereIn('quote_id', Quote::query()->where('customer_id', $customer->id)->select('id'));
        });
    }

    /**
     * Stock alerts are kept by e-mail address only: the ones of the customer's own addresses.
     *
     * @return Builder<StockAlert>
     */
    private function alerts(Customer $customer): Builder
    {
        $emails = PersonScrub::emailsOf($customer);

        return StockAlert::query()->when($emails === [], static fn (Builder $query): Builder => $query->whereRaw('false'))
            ->when($emails !== [], static fn (Builder $query): Builder => $query->whereIn(DB::raw('lower(email)'), $emails));
    }

    /**
     * An address as one line for the export.
     *
     * @param  array<array-key, mixed>|null  $address
     */
    private static function addressText(?array $address): ?string
    {
        if ($address === null) {
            return null;
        }
        $parts = [];
        foreach (['name', 'company', 'street', 'house_number', 'addition', 'postcode', 'city', 'country'] as $key) {
            if (is_scalar($address[$key] ?? null) && trim((string) $address[$key]) !== '') {
                $parts[] = trim((string) $address[$key]);
            }
        }

        return implode(' ', $parts);
    }
}
