<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Orderpick\ShipmentLine;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\OnAccount\OnAccount;
use App\Domains\Webshop\ShopPricer;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Changing an order after it was placed (TAK-0041): add an article, change a quantity, remove a line. One call is one
 * change: the lines, the totals and the stock reservation move together and the change is logged on the order (who,
 * when, what). Until picking has started (a pre-pick slip printed, or a shipment made) every change is possible; after
 * that lines can only be added, so nothing that was picked or shipped is touched. A paid order only grows, the extra
 * lines get an additional invoice. Staff may also add to an order that was already shipped: the order is opened again
 * (status `nieuw`, a new picking round) and the added line goes out as a later delivery (nalevering) or for pick-up.
 *
 * @phpstan-type Op array{op: string, line_id?: string, code?: string, qty?: int, unit_excl_cents?: int|null}
 * @phpstan-type Actor array{kind: string, id: string|null, name: string}
 * @phpstan-type AddedLine array{position: int, article_id: string|null, code: string, base_code: string, name: string, unit: string, qty: int, stock_per: int, vat_rate: int, unit_excl_cents: int, unit_incl_cents: int, line_excl_cents: int, line_incl_cents: int}
 */
final class OrderEditor
{
    public const string STAFF = 'staff';

    public const string CUSTOMER = 'klant';

    public function __construct(
        private readonly ShopPricer $pricer,
        private readonly CustomerDirectory $customers,
        private readonly OrderStock $stock,
        private readonly AuditLog $audit,
        private readonly Tenancy $tenancy,
        private readonly OnAccount $onAccount,
        private readonly OrderPayments $payments,
        private readonly OrderReservations $reservations,
    ) {}

    /**
     * Whether lines of this order can still be changed or removed (not only added): picking has not started.
     */
    public static function fullyEditable(WebOrder $order, bool $hasShipments): bool
    {
        return $order->status === WebOrder::NEW && $order->pay_status !== WebOrder::PAY_PAID && $order->packing_slip_printed_at === null && $order->picking_started_at === null && ! $hasShipments;
    }

    /**
     * Applies the changes to the order in one transaction and returns the fresh order.
     *
     * @param  list<Op>  $ops
     * @param  Actor  $actor
     *
     * @throws OrderRefused
     */
    public function change(string $orderId, array $ops, array $actor): WebOrder
    {
        if ($ops === []) {
            throw new OrderRefused(422, 'no_changes');
        }

        return DB::transaction(function () use ($orderId, $ops, $actor): WebOrder {
            $order = WebOrder::query()->whereKey($orderId)->lockForUpdate()->first();
            if ($order === null) {
                throw new OrderRefused(404, 'order_not_found');
            }
            // A shipped order can be added to by staff (reopened below); a cancelled order and a customer never.
            $reopen = $order->status === WebOrder::SHIPPED && $actor['kind'] === self::STAFF;
            if ($order->status !== WebOrder::NEW && ! $reopen) {
                throw new OrderRefused(409, 'order_not_open');
            }
            // A paid order only grows: extra lines get an additional invoice (the paid amount never changes).
            $paid = $order->pay_status === WebOrder::PAY_PAID;
            // A customer may raise a quantity on a paid order too; that becomes an added line with the difference (below).
            $allowed = $actor['kind'] === self::CUSTOMER ? ['add', 'qty'] : ['add'];
            if ($paid && array_filter($ops, static fn (array $op): bool => ! in_array($op['op'], $allowed, true)) !== []) {
                throw new OrderRefused(409, 'order_paid');
            }
            // An open checkout link still carries the old amount: a payment of it would never match the changed order.
            if (WebOrderPayment::query()->where('web_order_id', $order->id)->whereIn('status', OrderPayments::RUNNING)->exists()) {
                throw new OrderRefused(409, 'payment_open');
            }
            // Picking (TAK-0042) locks the order for the customer; staff may still add a line (additional invoice).
            if ($actor['kind'] === self::CUSTOMER && (! $order->customer_edit_allowed || $order->picking_started_at !== null)) {
                throw new OrderRefused(403, 'customer_edit_locked');
            }
            $shipped = $this->shippedPerLine($order->id);
            $full = self::fullyEditable($order, $shipped !== []);

            /** @var array<string, WebOrderLine> $lines */
            $lines = WebOrderLine::query()->where('web_order_id', $order->id)->orderBy('position')->get()->keyBy('id')->all();
            $before = $order->total_incl_cents;
            $summary = [];
            $added = [];
            $position = $lines === [] ? 0 : max(array_map(static fn (WebOrderLine $line): int => $line->position, array_values($lines)));
            $buyer = $this->buyerOf($order);

            foreach ($ops as $op) {
                if ($op['op'] === 'add') {
                    $position++;
                    $line = $this->addedLine($order, $op, $buyer, $position);
                    $added[] = $line;
                    $summary[] = ['op' => 'add', 'code' => $line['code'], 'name' => $line['name'], 'qty' => $line['qty'], 'unit_excl_cents' => $line['unit_excl_cents']];

                    continue;
                }
                $line = $lines[$op['line_id'] ?? ''] ?? null;
                if ($line === null) {
                    throw new OrderRefused(404, 'line_not_found');
                }
                if ($paid) {
                    // Target-based per line: the wanted quantity of THIS line counts what was already added for it, so a repeated
                    // request adds nothing (double click, retry). The origin of an added line is kept in the change summary.
                    $qty = (int) ($op['qty'] ?? 0);
                    $have = $line->qty + $this->raisedFrom($order->id, $line->id);
                    if ($qty < $have) {
                        throw new OrderRefused(409, 'order_paid');
                    }
                    if ($qty > $have) {
                        $position++;
                        $extra = $this->addedLine($order, ['op' => 'add', 'code' => $line->code, 'qty' => $qty - $have], $buyer, $position);
                        $added[] = $extra;
                        $summary[] = ['op' => 'add', 'code' => $extra['code'], 'name' => $extra['name'], 'qty' => $extra['qty'], 'unit_excl_cents' => $extra['unit_excl_cents'], 'from_line' => $line->id];
                    }

                    continue;
                }
                if (! $full) {
                    throw new OrderRefused(409, 'lines_locked');
                }
                if ($op['op'] === 'remove') {
                    $summary[] = ['op' => 'remove', 'code' => $line->code, 'name' => $line->name, 'qty' => $line->qty];
                    $line->delete();
                    unset($lines[$line->id]);

                    continue;
                }
                $qty = (int) ($op['qty'] ?? 0);
                if ($qty < 1) {
                    throw new OrderRefused(422, 'invalid_quantity');
                }
                $amounts = ManualOrders::amounts($line->unit_excl_cents, $qty, $line->vat_rate, $order->prices_excl);
                $summary[] = ['op' => 'qty', 'code' => $line->code, 'name' => $line->name, 'from' => $line->qty, 'qty' => $qty];
                $line->forceFill(['qty' => $qty, ...$amounts])->save();
            }

            // Nothing changed (a repeated request): no log line, no totals, no invoice.
            if ($summary === []) {
                return $order;
            }

            $totals = $this->totalsOf($order, array_values($lines), $added);
            // What a customer adds to an order on account or a paid order is invoiced afterwards, so that needs the same
            // permission as a new order on account (Melding: TAK-0371). Staff decide for themselves.
            if ($actor['kind'] === self::CUSTOMER && $totals['incl_cents'] > $before && ($paid || $order->payment_method === WebOrder::ON_ACCOUNT)
                && ! $this->onAccount->decide($order->customer_id, $totals['incl_cents'] - $before)['allowed']) {
                throw new OrderRefused(409, 'on_account_not_allowed');
            }

            $changeId = (string) Str::uuid();
            $now = now();
            $rows = [];
            foreach ($added as $line) {
                $rows[] = [...$line, 'id' => (string) Str::uuid(), 'tenant_id' => $this->tenancy->id(), 'web_order_id' => $order->id, 'created_at' => $now, 'updated_at' => $now];
            }
            DB::table('web_order_changes')->insert([
                'id' => $changeId,
                'tenant_id' => $this->tenancy->id(),
                'web_order_id' => $order->id,
                'actor_kind' => $actor['kind'],
                'actor_id' => $actor['id'],
                'actor_name' => mb_substr($actor['name'], 0, 120),
                'summary' => json_encode($summary, JSON_THROW_ON_ERROR),
                'total_before_cents' => $before,
                'total_after_cents' => $totals['incl_cents'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if ($rows !== []) {
                WebOrderLine::query()->insert(array_map(static fn (array $row): array => [...$row, 'added_by_change_id' => $changeId], $rows));
            }
            $order->forceFill([
                'excl_cents' => $totals['excl_cents'],
                'vat_cents' => $totals['vat_cents'],
                'total_incl_cents' => $totals['incl_cents'],
                // The shipping VAT follows the lines of its rate (VAT once per rate, Melding: TAK-0332).
                'shipping_vat_cents' => $totals['shipping_vat_cents'],
            ]);
            if ($reopen) {
                // Open again for a new round: the earlier picking and pre-pick slip belong to what was shipped already.
                $order->forceFill(['status' => WebOrder::NEW, 'picking_started_at' => null, 'picking_started_by' => null, 'picked_at' => null, 'packing_slip_printed_at' => null]);
                // The hold starts again for what is added; the old one passed long ago (Melding: TAK-0387).
                $order->forceFill(['reserved_until' => $order->payment_method === WebOrder::ON_ACCOUNT ? $this->reservations->accountHoldUntil() : null, 'reservation_released_at' => null]);
            }
            $order->save();
            $this->reserve($order, $shipped);
            // With fewer lines the deposit of the quote may cover the order.
            if (! $paid && $order->quote_id !== null && $order->isPrepaidSale()) {
                $this->payments->settleCovered($order);
            }
            $this->audit->record('bestelling_gewijzigd', $actor['id'], ['order' => $order->number, 'door' => $actor['kind'], 'wijzigingen' => count($summary)]);
            // The invoicer decides: only an order with a whole-order invoice gets an additional invoice; per-shipment invoices follow the shipment.
            if (($paid || $reopen) && $rows !== []) {
                DB::afterCommit(static fn () => WebOrderSupplemented::dispatch($order->id, $changeId));
            }

            return $order;
        });
    }

    /**
     * The quantity already added because a customer raised this line on a paid order (read from the change log).
     */
    private function raisedFrom(string $orderId, string $lineId): int
    {
        $total = 0;
        foreach (DB::table('web_order_changes')->where('tenant_id', $this->tenancy->id())->where('web_order_id', $orderId)->pluck('summary') as $summary) {
            $items = json_decode(is_string($summary) ? $summary : '[]', true);
            foreach (is_array($items) ? $items : [] as $item) {
                if (is_array($item) && ($item['from_line'] ?? null) === $lineId) {
                    $total += is_numeric($item['qty'] ?? null) ? (int) $item['qty'] : 0;
                }
            }
        }

        return $total;
    }

    /**
     * The new line of an `add` operation, priced for this buyer (staff may override the unit price).
     *
     * @param  Op  $op
     * @return AddedLine
     *
     * @throws OrderRefused
     */
    private function addedLine(WebOrder $order, array $op, Buyer $buyer, int $position): array
    {
        $qty = (int) ($op['qty'] ?? 0);
        $code = trim((string) ($op['code'] ?? ''));
        if ($qty < 1 || $code === '') {
            throw new OrderRefused(422, 'invalid_quantity');
        }
        $cart = $this->pricer->price([['code' => $code, 'qty' => $qty]], $buyer);
        $found = $cart['lines'][0] ?? null;
        if ($cart['missing'] !== [] || $found === null) {
            throw new OrderRefused(422, 'unknown_article', ['codes' => [$code]]);
        }
        $rate = $order->vat_shifted ? 0 : $found['vat_rate'];
        $override = $op['unit_excl_cents'] ?? null;
        $unit = $override ?? $found['unit_excl_cents'];
        // The shop amounts only when the order counts the same way: a private customer with an order from a quote has prices excl. VAT.
        $amounts = $override === null && ! $order->vat_shifted && $buyer->isBusiness() === $order->prices_excl
            ? ['unit_excl_cents' => $found['unit_excl_cents'], 'unit_incl_cents' => $found['unit_incl_cents'], 'line_excl_cents' => $found['line_excl_cents'], 'line_incl_cents' => $found['line_incl_cents']]
            : ManualOrders::amounts($unit, $found['qty'], $rate, $order->prices_excl);

        return [
            'position' => $position,
            'article_id' => $found['article_id'],
            'code' => mb_substr($found['code'], 0, 60),
            'base_code' => mb_substr($found['base_code'], 0, 60),
            'name' => $found['name'],
            'unit' => mb_substr($found['unit'] !== '' ? $found['unit'] : 'st', 0, 20),
            'qty' => $found['qty'],
            'stock_per' => $found['packaging']['factor'] ?? 1,
            'vat_rate' => $rate,
            ...$amounts,
        ];
    }

    /**
     * The order totals over the remaining lines and the lines to add, the shipping unchanged.
     *
     * @param  list<WebOrderLine>  $lines
     * @param  list<AddedLine>  $added
     * @return array{excl_cents: int, vat_cents: int, incl_cents: int, shipping_vat_cents: int}
     */
    private function totalsOf(WebOrder $order, array $lines, array $added): array
    {
        $all = [];
        foreach ($lines as $line) {
            $all[] = ['vat_rate' => $line->vat_rate, 'line_excl_cents' => $line->line_excl_cents, 'line_incl_cents' => $line->line_incl_cents];
        }
        foreach ($added as $line) {
            $all[] = ['vat_rate' => $line['vat_rate'], 'line_excl_cents' => $line['line_excl_cents'], 'line_incl_cents' => $line['line_incl_cents']];
        }
        $totals = ManualOrders::totals($all, $order->prices_excl, $order->shipping_excl_cents, $order->vat_shifted);

        return ['excl_cents' => $totals['excl_cents'], 'vat_cents' => $totals['vat_cents'], 'incl_cents' => $totals['incl_cents'], 'shipping_vat_cents' => $totals['shipping_vat_cents']];
    }

    /**
     * Holds the stock of what is still to ship (ordered minus shipped, in the base unit) again, as far as it is free;
     * the rest waits as backorder. An order whose hold was released stays released.
     *
     * @param  array<string, int>  $shipped
     */
    private function reserve(WebOrder $order, array $shipped): void
    {
        if ($order->reservation_released_at !== null) {
            return;
        }
        $wanted = [];
        foreach (WebOrderLine::query()->select(['id', 'article_id', 'qty', 'stock_per'])->where('web_order_id', $order->id)->whereNotNull('article_id')->get() as $line) {
            $open = $line->qty - ($shipped[$line->id] ?? 0);
            if ($open > 0) {
                $wanted[] = ['article_id' => (string) $line->article_id, 'qty' => $open * $line->stock_per];
            }
        }
        // Free what the order holds first: the free stock counts that hold as taken.
        $this->stock->release($order);
        $this->stock->reserveAvailable($order, $wanted);
    }

    /**
     * Quantity shipped so far per order line id.
     *
     * @return array<string, int>
     */
    private function shippedPerLine(string $orderId): array
    {
        $sums = [];
        foreach (ShipmentLine::query()->select(['web_order_line_id', 'qty'])->whereIn('shipment_id', DB::table('web_order_shipments')->where('web_order_id', $orderId)->select('id'))->get() as $row) {
            $sums[$row->web_order_line_id] = ($sums[$row->web_order_line_id] ?? 0) + $row->qty;
        }

        return $sums;
    }

    private function buyerOf(WebOrder $order): Buyer
    {
        $profile = $order->customer_id === null ? null : $this->customers->pricingProfile($order->customer_id);

        return $profile === null ? Buyer::guest() : Buyer::fromProfile($profile);
    }
}
