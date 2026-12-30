<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Audit\AuditLog;
use App\Domains\Orderpick\ShipmentLine;
use App\Domains\Stock\PhaseOutLimit;
use App\Domains\Stock\Quantity;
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
 * An order placed in the shop follows the rules of the checkout (Melding: TAK-0529): a changed article gets the price of its
 * new quantity and the shipping cost follows the order as long as it is not paid or shipped. An order staff entered or
 * made from a quote keeps its agreed prices and shipping cost. A customer cannot order more than the stock, below the
 * wholesale terms, or what cannot be delivered; staff can, and see it in the change log.
 *
 * @phpstan-import-type PricedLine from ShopPricer
 * @phpstan-import-type ChangeLine from OrderChangeTerms
 * @phpstan-import-type Delivery from OrderChangeTerms
 *
 * @phpstan-type Op array{op: string, line_id?: string, code?: string, qty?: int, unit_excl_cents?: int|null}
 * @phpstan-type Actor array{kind: string, id: string|null, name: string}
 * @phpstan-type AddedLine array{position: int, article_id: string|null, code: string, base_code: string, name: string, unit: string, qty: int, stock_per: int, vat_rate: int, unit_excl_cents: int, unit_incl_cents: int, line_excl_cents: int, line_incl_cents: int}
 * @phpstan-type Addition array{position: int, code: string, qty: int, unit_excl_cents: int|null, from_line: string|null}
 */
final class OrderEditor
{
    public const string STAFF = 'staff';

    public const string CUSTOMER = 'klant';

    public function __construct(
        private readonly OrderChangeTerms $terms,
        private readonly OrderStock $stock,
        private readonly AuditLog $audit,
        private readonly Tenancy $tenancy,
        private readonly OnAccount $onAccount,
        private readonly OrderPayments $payments,
        private readonly OrderReservations $reservations,
        private readonly PhaseOutLimit $phaseOut,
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
            $buyer = $this->terms->buyerOf($order);
            $customer = $actor['kind'] === self::CUSTOMER;
            $shopOrder = $order->source === WebOrder::SOURCE_SHOP;
            $linesBefore = array_map(self::changeLine(...), array_values($lines));
            $openBefore = $this->openPerArticle(array_values($lines), [], $shipped);
            /** @var array<string, true> $touched codes whose quantity changes */
            $touched = [];
            /** @var array<string, true> $raised codes that are ordered more of */
            $raised = [];

            foreach ($ops as $op) {
                if ($op['op'] === 'add') {
                    $position++;
                    $added[] = $this->addition($op, $position);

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
                        $added[] = $this->addition(['op' => 'add', 'code' => $line->code, 'qty' => $qty - $have], $position, $line->id);
                    }

                    continue;
                }
                if (! $full) {
                    throw new OrderRefused(409, 'lines_locked');
                }
                $touched[$line->code] = true;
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
                if ($qty > $line->qty) {
                    $raised[$line->code] = true;
                }
                $summary[] = ['op' => 'qty', 'code' => $line->code, 'name' => $line->name, 'from' => $line->qty, 'qty' => $qty];
                $line->qty = $qty;
            }

            // Nothing changed (a repeated request): no log line, no totals, no invoice.
            if ($summary === [] && $added === []) {
                return $order;
            }

            // The order holds this stock itself: free it first (reserve() below takes it again), so a customer can use it.
            // Two customers who raise their orders at the same moment wait for each other, so both never get the last pieces.
            if ($customer) {
                if ($order->customer_id !== null) {
                    $this->onAccount->lock($order->customer_id);
                }
                $this->stock->lock();
                if ($order->reservation_released_at === null) {
                    $this->stock->release($order);
                }
            }
            $quantities = [];
            foreach ([...array_column($linesBefore, 'code'), ...array_column($added, 'code')] as $code) {
                $quantities[$code] = 0;
            }
            foreach ($lines as $line) {
                $quantities[$line->code] += $line->qty;
            }
            foreach ($added as $line) {
                $quantities[$line['code']] += $line['qty'];
                $touched[$line['code']] = true;
                $raised[$line['code']] = true;
            }
            // A code that leaves the order altogether is still priced, for its weight in the shipping cost before the change.
            $priced = $this->terms->price(array_map(static fn (int $qty): int => max(1, $qty), $quantities), $buyer);

            $newLines = [];
            foreach ($added as $addition) {
                $line = $this->addedLine($order, $addition, $priced[$addition['code']] ?? null);
                $newLines[] = $line;
                $summary[] = ['op' => 'add', 'code' => $line['code'], 'name' => $line['name'], 'qty' => $line['qty'], 'unit_excl_cents' => $line['unit_excl_cents'],
                    // Later changes leave a price that staff typed alone.
                    'agreed' => $addition['unit_excl_cents'] !== null,
                    ...($addition['from_line'] !== null ? ['from_line' => $addition['from_line']] : [])];
            }
            $agreed = $shopOrder && $full ? $this->agreedLines($order->id) : [];
            foreach ($lines as $line) {
                $price = $shopOrder && $full && isset($touched[$line->code]) && ! isset($agreed[$line->id]) ? ($priced[$line->code] ?? null) : null;
                if ($price !== null || $line->isDirty('qty')) {
                    $line->forceFill(ManualOrders::amounts($price['unit_excl_cents'] ?? $line->unit_excl_cents, $line->qty, $line->vat_rate, $order->prices_excl))->save();
                }
            }
            if ($customer) {
                $checked = array_filter($quantities, static fn (int $qty, int|string $code): bool => $qty > 0 && isset(($shopOrder ? $touched : $raised)[$code]), ARRAY_FILTER_USE_BOTH);
                $this->terms->guard(array_intersect_key($priced, $checked), $this->openPerArticle(array_values($lines), $newLines, $shipped), array_map('strval', array_keys($raised)));
            }

            $linesAfter = [...array_map(self::changeLine(...), array_values($lines)), ...$newLines];
            $note = $this->shipping($order, $this->terms->delivery($order, $linesBefore, $priced, $buyer), $this->terms->delivery($order, $linesAfter, $priced, $buyer), $shopOrder && ! $paid && ! $reopen && $shipped === [], $customer && $raised !== [], $shopOrder);
            if ($note !== null) {
                $summary[] = $note;
            }
            $totals = $this->totalsOf($order, array_values($lines), $newLines);
            // What a customer adds to an order on account or a paid order is invoiced afterwards, so that needs the same
            // permission as a new order on account (Melding: TAK-0371). Staff decide for themselves.
            if ($actor['kind'] === self::CUSTOMER && $totals['incl_cents'] > $before && ($paid || $order->payment_method === WebOrder::ON_ACCOUNT)
                && ! $this->onAccount->decide($order->customer_id, $totals['incl_cents'] - $before)['allowed']) {
                throw new OrderRefused(409, 'on_account_not_allowed');
            }

            $changeId = (string) Str::uuid7();
            $now = now();
            $rows = [];
            foreach ($newLines as $line) {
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
            $this->reserve($order, $shipped, $openBefore);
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
     * The lines of the order whose price staff typed themselves when they added them; a line staff added before this was
     * recorded counts as agreed too.
     *
     * @return array<string, true>
     */
    private function agreedLines(string $orderId): array
    {
        $changes = [];
        foreach (DB::table('web_order_changes')->where('tenant_id', $this->tenancy->id())->where('web_order_id', $orderId)->where('actor_kind', self::STAFF)->get(['id', 'summary']) as $change) {
            $items = json_decode(is_string($change->summary) ? $change->summary : '[]', true);
            foreach (is_array($items) ? $items : [] as $item) {
                if (is_array($item) && ($item['op'] ?? null) === 'add' && ($item['agreed'] ?? true) === true && is_string($item['code'] ?? null) && is_int($item['unit_excl_cents'] ?? null) && is_string($change->id)) {
                    $changes[$change->id.'|'.$item['code'].'|'.$item['unit_excl_cents']] = true;
                }
            }
        }
        $agreed = [];
        if ($changes !== []) {
            foreach (DB::table('web_order_lines')->where('tenant_id', $this->tenancy->id())->where('web_order_id', $orderId)->whereNotNull('added_by_change_id')->get(['id', 'code', 'unit_excl_cents', 'added_by_change_id']) as $line) {
                if (is_string($line->id) && is_string($line->code) && is_string($line->added_by_change_id) && is_int($line->unit_excl_cents) && isset($changes[$line->added_by_change_id.'|'.$line->code.'|'.$line->unit_excl_cents])) {
                    $agreed[$line->id] = true;
                }
            }
        }

        return $agreed;
    }

    /**
     * The shipping cost after the change. An order of the shop that can still change gets the cost of what it became, but
     * only when the change makes a difference: a new tariff alone changes nothing. Otherwise the cost stays: a customer is
     * refused when it would rise (the extra cost has no place on a paid or shipped order), staff find it in the log.
     *
     * @param  Delivery  $before
     * @param  Delivery  $after
     * @return array<string, int|string>|null a note for the change log
     *
     * @throws OrderRefused
     */
    private function shipping(WebOrder $order, array $before, array $after, bool $follows, bool $customerRaises, bool $shopOrder): ?array
    {
        $note = ['code' => '', 'name' => 'Verzendkosten', 'qty' => 0];
        if (! $after['possible'] && $before['possible']) {
            if ($customerRaises) {
                throw new OrderRefused(409, 'change_not_deliverable');
            }

            return [...$note, 'op' => 'undeliverable'];
        }
        if ($before['excl_cents'] === null || $after['excl_cents'] === null || [$before['excl_cents'], $before['vat_cents']] === [$after['excl_cents'], $after['vat_cents']]) {
            return null;
        }
        if ($follows) {
            $from = $order->shipping_excl_cents;
            $order->shipping_excl_cents = $after['excl_cents'];
            $order->shipping_vat_cents = $after['vat_cents'];

            return $from === $after['excl_cents'] ? null : [...$note, 'op' => 'shipping', 'from_cents' => $from, 'to_cents' => $after['excl_cents']];
        }
        if ($after['excl_cents'] <= $before['excl_cents']) {
            return null;
        }
        if ($customerRaises && $shopOrder) {
            throw new OrderRefused(409, 'shipping_cost_rises');
        }

        return [...$note, 'op' => 'shipping_kept', 'from_cents' => $order->shipping_excl_cents, 'to_cents' => $after['excl_cents']];
    }

    /**
     * @return ChangeLine
     */
    public static function changeLine(WebOrderLine $line): array
    {
        return [
            'article_id' => $line->article_id, 'code' => $line->code, 'base_code' => $line->base_code, 'name' => $line->name, 'qty' => $line->qty,
            'stock_per' => $line->stock_per, 'vat_rate' => $line->vat_rate, 'line_excl_cents' => $line->line_excl_cents, 'line_incl_cents' => $line->line_incl_cents,
        ];
    }

    /**
     * What is still to ship per article, in the base unit.
     *
     * @param  list<WebOrderLine>  $lines
     * @param  list<AddedLine>  $added
     * @param  array<string, int>  $shipped
     * @return array<string, int>
     */
    private function openPerArticle(array $lines, array $added, array $shipped): array
    {
        $open = [];
        foreach ($lines as $line) {
            if ($line->article_id !== null) {
                $open[$line->article_id] = ($open[$line->article_id] ?? 0) + max(0, $line->qty - ($shipped[$line->id] ?? 0)) * $line->stock_per;
            }
        }
        foreach ($added as $line) {
            if ($line['article_id'] !== null) {
                $open[$line['article_id']] = ($open[$line['article_id']] ?? 0) + $line['qty'] * $line['stock_per'];
            }
        }

        return $open;
    }

    /**
     * What an `add` operation asks for.
     *
     * @param  Op  $op
     * @return Addition
     *
     * @throws OrderRefused
     */
    private function addition(array $op, int $position, ?string $fromLine = null): array
    {
        $qty = (int) ($op['qty'] ?? 0);
        $code = mb_strtoupper(trim((string) ($op['code'] ?? '')));
        if ($qty < 1 || $code === '') {
            throw new OrderRefused(422, 'invalid_quantity');
        }

        return ['position' => $position, 'code' => $code, 'qty' => min(ShopPricer::MAX_QTY, $qty), 'unit_excl_cents' => $op['unit_excl_cents'] ?? null, 'from_line' => $fromLine];
    }

    /**
     * The new line of an addition: the price of this buyer at the whole quantity of the order, or the price staff typed.
     *
     * @param  Addition  $addition
     * @param  PricedLine|null  $found
     * @return AddedLine
     *
     * @throws OrderRefused
     */
    private function addedLine(WebOrder $order, array $addition, ?array $found): array
    {
        if ($found === null) {
            throw new OrderRefused(422, 'unknown_article', ['codes' => [$addition['code']]]);
        }
        $rate = $order->vat_shifted ? 0 : $found['vat_rate'];

        return [
            'position' => $addition['position'],
            'article_id' => $found['article_id'],
            'code' => mb_substr($found['code'], 0, 60),
            'base_code' => mb_substr($found['base_code'], 0, 60),
            'name' => $found['name'],
            'unit' => mb_substr($found['unit'] !== '' ? $found['unit'] : 'st', 0, 20),
            'qty' => $addition['qty'],
            'stock_per' => $found['packaging']['factor'] ?? 1,
            'vat_rate' => $rate,
            ...ManualOrders::amounts($addition['unit_excl_cents'] ?? $found['unit_excl_cents'], $addition['qty'], $rate, $order->prices_excl),
        ];
    }

    /**
     * The order totals over the remaining lines and the lines to add, with the shipping cost of the order.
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
        $totals = ManualOrders::totals($all, $order->prices_excl, $order->shipping_excl_cents, $order->vat_shifted, $order->shipping_vat_cents);

        return ['excl_cents' => $totals['excl_cents'], 'vat_cents' => $totals['vat_cents'], 'incl_cents' => $totals['incl_cents'], 'shipping_vat_cents' => $totals['shipping_vat_cents']];
    }

    /**
     * Holds the stock of what is still to ship (ordered minus shipped, in the base unit) again, as far as it is free;
     * the rest waits as backorder. An order whose hold was released stays released.
     *
     * More of a phased-out article than there is, is refused; what the order waited for already may stay (Melding: TAK-0589).
     *
     * @param  array<string, int>  $shipped
     * @param  array<string, int>  $openBefore  article id => what the order still needed before the change, in the base unit
     *
     * @throws OrderRefused
     */
    private function reserve(WebOrder $order, array $shipped, array $openBefore): void
    {
        $wanted = [];
        foreach (WebOrderLine::query()->select(['id', 'article_id', 'qty', 'stock_per'])->where('web_order_id', $order->id)->whereNotNull('article_id')->get() as $line) {
            $open = $line->qty - ($shipped[$line->id] ?? 0);
            if ($open > 0) {
                $wanted[] = ['article_id' => (string) $line->article_id, 'qty' => $open * $line->stock_per];
            }
        }
        // Free what the order holds first: the free stock counts that hold as taken.
        $this->stock->lock();
        $released = $order->reservation_released_at !== null;
        if (! $released) {
            $this->stock->release($order);
        }
        $this->phaseOut->guard(PhaseOutLimit::perArticle($wanted), array_map(static fn (int $qty): int => $qty * Quantity::SCALE, $openBefore));
        if (! $released) {
            $this->stock->reserveAvailable($order, $wanted);
        }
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
}
