<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\WebReturnCreditor;
use App\Domains\Orderpick\OrderShipped;
use App\Domains\Orderpick\Shipments;
use App\Domains\Webshop\Refunds\Refunds;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * "Rest laten vervallen" (Melding: TAK-0529): the customer does not want the rest of a partly shipped order any more. The
 * lines go to what was shipped, the totals and the reservation follow, and the order is shipped. What was invoiced for
 * the order as a whole is credited for the pieces that dropped out, and an online payment goes back for that part.
 *
 * Lines without an article (labour, a discount) do not drop out: they belong to the order as agreed. When one is still
 * open the order stays open with that line alone, and staff ship it as usual.
 */
final class OrderRemainder
{
    public function __construct(
        private readonly OrderStock $stock,
        private readonly OrderPayments $payments,
        private readonly WebReturnCreditor $creditor,
        private readonly Refunds $refunds,
        private readonly AuditLog $audit,
    ) {}

    /**
     * @return array{refund_cents: int, by_hand_cents: int} what goes back online, and what staff have to pay back themselves
     *
     * @throws OrderRefused
     */
    public function drop(string $orderId, User $actor): array
    {
        return DB::transaction(function () use ($orderId, $actor): array {
            $order = WebOrder::query()->whereKey($orderId)->lockForUpdate()->first() ?? throw new OrderRefused(404, 'order_not_found');
            $lines = WebOrderLine::query()->where('web_order_id', $order->id)->orderBy('position')->get();
            $shipped = Shipments::shippedPerLine(array_values($lines->map(static fn (WebOrderLine $line): string => $line->id)->all()));
            if ($order->status !== WebOrder::NEW || $shipped === []) {
                throw new OrderRefused(409, 'no_remainder');
            }
            $paid = $order->pay_status === WebOrder::PAY_PAID;
            if ($paid && ! $actor->hasRight('verkooporders.terugbetalen')) {
                throw new OrderRefused(403, 'refund_right_needed');
            }
            if ($this->payments->running($order)) {
                throw new OrderRefused(409, 'payment_running');
            }

            $dropped = [];
            $kept = [];
            $open = false;
            foreach ($lines as $line) {
                $left = $line->qty - ($shipped[$line->id] ?? 0);
                if ($left > 0 && $line->article_id !== null) {
                    $dropped[] = ['line' => $line, 'qty' => $left];
                } else {
                    $open = $open || $left > 0;
                }
                if ($line->article_id === null || $left < $line->qty) {
                    $kept[] = $line;
                }
            }
            if ($dropped === []) {
                throw new OrderRefused(409, 'no_remainder');
            }
            // The credit reads the lines as they were ordered, so it comes before they change.
            $credited = $this->creditor->creditDropped($order, $dropped);
            $before = $order->total_incl_cents;
            foreach ($dropped as ['line' => $line, 'qty' => $left]) {
                if ($left === $line->qty) {
                    $line->delete();

                    continue;
                }
                $qty = $line->qty - $left;
                $line->forceFill(['qty' => $qty, ...ManualOrders::amounts($line->unit_excl_cents, $qty, $line->vat_rate, $order->prices_excl)])->save();
            }
            $totals = ManualOrders::totals(array_map(static fn (WebOrderLine $line): array => [
                'vat_rate' => $line->vat_rate, 'line_excl_cents' => $line->line_excl_cents, 'line_incl_cents' => $line->line_incl_cents,
            ], $kept), $order->prices_excl, $order->shipping_excl_cents, $order->vat_shifted);
            $order->forceFill([
                'excl_cents' => $totals['excl_cents'], 'vat_cents' => $totals['vat_cents'], 'total_incl_cents' => $totals['incl_cents'], 'shipping_vat_cents' => $totals['shipping_vat_cents'],
                'status' => $open ? WebOrder::NEW : WebOrder::SHIPPED,
            ])->save();
            $this->stock->release($order);

            $now = now();
            DB::table('web_order_changes')->insert([
                'id' => (string) Str::uuid(), 'tenant_id' => $order->tenant_id, 'web_order_id' => $order->id,
                'actor_kind' => OrderEditor::STAFF, 'actor_id' => $actor->id, 'actor_name' => mb_substr($actor->name, 0, 120),
                'summary' => json_encode(array_map(static fn (array $row): array => ['op' => 'drop', 'code' => $row['line']->code, 'name' => $row['line']->name, 'qty' => $row['qty']], $dropped), JSON_THROW_ON_ERROR),
                'total_before_cents' => $before, 'total_after_cents' => $order->total_incl_cents, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->audit->record('webshop.order_rest_dropped', $actor->id, ['order' => $order->number, 'lines' => count($dropped)]);

            $back = $paid ? ($credited ?? max(0, $before - $order->total_incl_cents)) : 0;
            $online = min($back, $this->refunds->refundable($order));
            if ($online > 0) {
                $this->refunds->request($order, $online, null, 'Rest van de bestelling vervallen', $actor);
            }
            if (! $open) {
                DB::afterCommit(static fn () => OrderShipped::dispatch($order->id));
            }

            return ['refund_cents' => $online, 'by_hand_cents' => $back - $online];
        });
    }
}
