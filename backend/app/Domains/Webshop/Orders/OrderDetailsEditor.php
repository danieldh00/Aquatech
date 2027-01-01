<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Audit\AuditLog;
use App\Domains\Orderpick\Shipment;
use App\Domains\Purchasing\CustomerOrders\CustomerOrderSupply;
use App\Domains\Purchasing\CustomerOrders\DeliveryAddress;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Webshop\SalesShipments\SalesShipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Staff correct the delivery address, e-mail address or phone number of an order that is not shipped yet (Melding: TAK-0544),
 * also when it is paid. The amounts never change: another country that would change the VAT or the shipping cost is
 * refused, another postcode with other shipping cost only gets a note in the change log. The log names the fields, never their
 * contents, so nothing personal stays behind when the order is anonymised.
 *
 * @phpstan-import-type Address from OrderPlacer
 *
 * @phpstan-type Stale array{labels: list<int>, slip: bool, shipments: list<string>, purchase_orders: list<string>}
 */
final class OrderDetailsEditor
{
    private const array NAMES = ['address' => 'Afleveradres', 'email' => 'E-mailadres', 'phone' => 'Telefoonnummer'];

    public function __construct(private readonly OrderChangeTerms $terms, private readonly AuditLog $audit, private readonly CustomerOrderSupply $supply) {}

    /**
     * @param  array{address: Address, email: string, phone: string|null}  $wanted
     * @return Stale what still carries the old address
     *
     * @throws OrderRefused
     */
    public function update(string $orderId, array $wanted, User $actor): array
    {
        return DB::transaction(function () use ($orderId, $wanted, $actor): array {
            $order = WebOrder::query()->select([...WebOrder::COLUMNS, 'tenant_id', 'packing_slip_printed_at'])->whereKey($orderId)->lockForUpdate()->first()
                ?? throw new OrderRefused(404, 'order_not_found');
            if ($order->status !== WebOrder::NEW) {
                throw new OrderRefused(409, 'details_locked');
            }
            if ($wanted['email'] === '' && $order->source === WebOrder::SOURCE_SHOP) {
                throw new OrderRefused(422, 'details_need_email');
            }
            $before = clone $order;
            $changed = [];
            foreach ($wanted as $field => $value) {
                if (self::plain($order->getAttribute($field)) !== self::plain($value)) {
                    $order->setAttribute($field, $value);
                    $changed[] = $field;
                }
            }
            if ($changed === []) {
                return ['labels' => [], 'slip' => false, 'shipments' => [], 'purchase_orders' => []];
            }
            $moved = in_array('address', $changed, true);
            $note = $moved ? $this->shippingNote($before, $order) : null;
            $order->save();
            if ($moved) {
                $this->supply->followAddress($order->id, PurchasingOrderSource::address($before), PurchasingOrderSource::address($order));
            }

            $now = now();
            $summary = [['op' => 'details', 'code' => '', 'name' => implode(', ', array_map(static fn (string $field): string => self::NAMES[$field], $changed)), 'qty' => 0], ...($note === null ? [] : [$note])];
            DB::table('web_order_changes')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $order->tenant_id, 'web_order_id' => $order->id,
                'actor_kind' => OrderEditor::STAFF, 'actor_id' => $actor->id, 'actor_name' => mb_substr($actor->name, 0, 120),
                'summary' => json_encode($summary, JSON_THROW_ON_ERROR),
                'total_before_cents' => $order->total_incl_cents, 'total_after_cents' => $order->total_incl_cents, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->audit->record('webshop.order_details_changed', $actor->id, ['order' => $order->number, 'fields' => implode(', ', $changed)]);

            return $moved ? $this->stale($order) : ['labels' => [], 'slip' => false, 'shipments' => [], 'purchase_orders' => []];
        });
    }

    /** A value to compare: a stored address may hold its keys in another order, and an empty company as "" or not at all. */
    private static function plain(mixed $value): string
    {
        if (is_array($value)) {
            $value = array_filter($value, static fn (mixed $part): bool => $part !== null && $part !== '');
            ksort($value);
        }

        return json_encode($value ?? '', JSON_THROW_ON_ERROR);
    }

    /**
     * Refuses another country with an effect on the money; anything else that makes delivery dearer or impossible is
     * noted for staff, as after a change of the lines.
     *
     * @return array<string, int|string>|null
     *
     * @throws OrderRefused
     */
    private function shippingNote(WebOrder $before, WebOrder $after): ?array
    {
        $from = $before->address['country'] ?? 'NL';
        $to = $after->address['country'] ?? 'NL';
        $lines = array_map(OrderEditor::changeLine(...), array_values(WebOrderLine::query()->select(WebOrderLine::COLUMNS)->where('web_order_id', $after->id)->get()->all()));
        $buyer = $this->terms->buyerOf($after);
        $quantities = [];
        foreach ($lines as $line) {
            if ($line['article_id'] !== null) {
                $quantities[$line['code']] = ($quantities[$line['code']] ?? 0) + $line['qty'];
            }
        }
        $priced = $this->terms->price($quantities, $buyer);
        $old = $this->terms->delivery($before, $lines, $priced, $buyer);
        $new = $this->terms->delivery($after, $lines, $priced, $buyer);
        if ($from !== $to) {
            $number = (string) $after->vat_number;
            $vat = $after->vat_shifted || ($buyer->isBusiness() && VatShift::fits($number, $to, $after->shipping_method));
            // Without a rate for the new country nobody knows whether the shipping cost stays the same.
            if ($vat || ($new['excl_cents'] === null && $after->shipping_method !== 'ophalen') || [$new['excl_cents'], $new['vat_cents']] !== [$old['excl_cents'], $old['vat_cents']]) {
                throw new OrderRefused(409, 'country_changes_amount');
            }
        }
        $note = ['code' => '', 'name' => 'Verzendkosten', 'qty' => 0];
        if (! $new['possible'] && $old['possible']) {
            return [...$note, 'op' => 'undeliverable'];
        }

        return $old['excl_cents'] === null || $new['excl_cents'] === null || $new['excl_cents'] <= $old['excl_cents'] ? null
            : [...$note, 'op' => 'shipping_kept', 'from_cents' => $after->shipping_excl_cents, 'to_cents' => $new['excl_cents']];
    }

    /**
     * What was made with the old address and does not follow by itself.
     *
     * @return Stale
     */
    private function stale(WebOrder $order): array
    {
        return [
            'labels' => array_values(Shipment::query()->where('web_order_id', $order->id)->whereNotNull('label_at')->orderBy('number')->get(['number'])->map(static fn (Shipment $shipment): int => $shipment->number)->all()),
            'slip' => $order->packing_slip_printed_at !== null,
            'shipments' => array_values(SalesShipment::query()->where('web_order_id', $order->id)->whereIn('status', [SalesShipment::PLANNED, SalesShipment::UNDERWAY])->orderBy('number')->get(['number'])->map(static fn (SalesShipment $shipment): string => $shipment->number)->all()),
            'purchase_orders' => array_values(PurchaseOrder::query()->where('web_order_id', $order->id)->where('delivery_kind', PurchaseOrder::TO_CUSTOMER)->whereIn('status', PurchaseOrder::OPEN_STATUSES)->orderBy('number')->get(['number', 'delivery_to'])
                ->reject(static fn (PurchaseOrder $purchase): bool => DeliveryAddress::same($purchase->delivery_to, PurchasingOrderSource::address($order)))->map(static fn (PurchaseOrder $purchase): string => $purchase->number)->all()),
        ];
    }
}
