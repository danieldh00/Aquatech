<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Orderpick\OrderSource;
use App\Domains\Orderpick\PickOrder;
use App\Domains\Orderpick\PickOrderLine;
use App\Domains\Webshop\Refunds\PaidBack;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * The webshop orders for the orderpick app (ADR 0055): only what is needed to pick, ship and label, never prices.
 * An order can be picked when it is new and either on account or paid online; a dropshipping order only once the
 * customer's own packing slip is there (ADR 0093). An order whose whole payment went back, or is on its way back, is never
 * picked (Melding: TAK-0529).
 */
final class FulfilmentOrders implements OrderSource
{
    public function __construct(private readonly OrderInvoices $invoices) {}

    private const array COLUMNS = ['id', 'number', 'status', 'payment_method', 'pay_status', 'shipping_method', 'customer_group', 'created_at', 'name', 'email', 'phone', 'address', 'dropshipping', 'allow_partial', 'packing_slip_printed_at', 'picking_started_at', 'picking_started_by', 'picked_at'];

    public function pickable(int $limit): array
    {
        $orders = self::pickableQuery(WebOrder::query())
            ->select(self::COLUMNS)->withExists('slip')
            ->with(['lines' => fn ($query) => $query->select(WebOrderLine::COLUMNS)])
            ->orderBy('created_at')->orderBy('number')
            ->limit($limit)
            ->get();

        return array_values(array_map(static fn (WebOrder $order): PickOrder => self::brief($order), $orders->all()));
    }

    public function withBackorders(int $limit, array $shortIds = []): array
    {
        $orders = self::pickableQuery(WebOrder::query())
            ->where(static fn (Builder $query): Builder => self::touched($query)->when($shortIds !== [], static fn (Builder $or): Builder => $or->orWhereIn('id', $shortIds)))
            ->select(self::COLUMNS)->withExists('slip')
            ->with(['lines' => fn ($query) => $query->select(WebOrderLine::COLUMNS)])
            ->orderBy('created_at')->orderBy('number')
            ->limit($limit)
            ->get();

        return array_values(array_map(static fn (WebOrder $order): PickOrder => self::brief($order), $orders->all()));
    }

    public function untouched(): array
    {
        $rows = WebOrderLine::query()->toBase()->selectRaw('web_order_id, article_id, sum(qty * greatest(1, stock_per)) as pieces')
            ->whereNotNull('article_id')
            ->whereIn('web_order_id', self::pickableQuery(WebOrder::query())->whereNot(self::touched(...))->select('id'))
            ->groupBy('web_order_id', 'article_id')->get();
        $open = [];
        foreach ($rows as $row) {
            /** @var object{web_order_id: string, article_id: string, pieces: int|string} $row */
            $open[$row->web_order_id][$row->article_id] = (int) $row->pieces;
        }

        return $open;
    }

    public function inPicking(array $articleIds, CarbonImmutable $since): array
    {
        $orders = WebOrder::query()->whereNotNull('picking_started_at')
            ->where(static fn (Builder $query): Builder => $query->where('status', WebOrder::NEW)->orWhere(static fn (Builder $shipped): Builder => $shipped->where('status', WebOrder::SHIPPED)
                ->whereExists(static fn (QueryBuilder $sub): QueryBuilder => $sub->selectRaw('1')->from('web_order_shipments')->whereColumn('web_order_shipments.web_order_id', 'web_orders.id')->where('web_order_shipments.created_at', '>', $since))))
            ->whereHas('lines', static fn (Builder $query): Builder => $query->whereIn('article_id', $articleIds))
            ->select(self::COLUMNS)->withExists('slip')
            ->with(['lines' => fn ($query) => $query->select(WebOrderLine::COLUMNS)])
            ->orderBy('picking_started_at')->orderBy('number')
            ->get();

        return array_values(array_map(static fn (WebOrder $order): PickOrder => self::brief($order), $orders->all()));
    }

    public function find(string $id): ?PickOrder
    {
        $order = WebOrder::query()->select(self::COLUMNS)->withExists('slip')->with(['lines' => fn ($query) => $query->select(WebOrderLine::COLUMNS)])->find($id);

        return $order === null ? null : self::brief($order, self::paidBack($order));
    }

    public function lockForShipping(string $id): ?PickOrder
    {
        $order = WebOrder::query()->select(self::COLUMNS)->lockForUpdate()->find($id);
        $order?->setAttribute('slip_exists', $order->dropshipping && WebOrderSlip::query()->where('web_order_id', $order->id)->exists());
        if ($order === null) {
            return null;
        }
        $order->setRelation('lines', WebOrderLine::query()->select(WebOrderLine::COLUMNS)->where('web_order_id', $order->id)->orderBy('position')->get());

        return self::brief($order, self::paidBack($order));
    }

    public function markShipped(string $id): bool
    {
        return DB::table('web_orders')
            ->where('id', $id)
            ->where('tenant_id', app(Tenancy::class)->id())
            ->where('status', WebOrder::NEW)
            ->update(['status' => WebOrder::SHIPPED, 'updated_at' => now()]) === 1;
    }

    public function markSlipsPrinted(array $ids): void
    {
        DB::table('web_orders')
            ->where('tenant_id', app(Tenancy::class)->id())
            ->whereIn('id', $ids)
            ->update(['packing_slip_printed_at' => now()]);
    }

    public function setPicking(string $id, ?CarbonImmutable $startedAt, ?string $startedBy, ?CarbonImmutable $pickedAt): void
    {
        DB::table('web_orders')
            ->where('id', $id)
            ->where('tenant_id', app(Tenancy::class)->id())
            ->update(['picking_started_at' => $startedAt, 'picking_started_by' => $startedBy, 'picked_at' => $pickedAt, 'updated_at' => now()]);
    }

    public function hasOpenSupplement(string $id): bool
    {
        return $this->invoices->hasOpenSupplement($id);
    }

    /**
     * Keeps the orders that can be picked.
     *
     * @param  Builder<WebOrder>  $query
     * @return Builder<WebOrder>
     */
    public static function pickableQuery(Builder $query): Builder
    {
        return PaidBack::without($query)->where('status', WebOrder::NEW)->where(function (Builder $query): void {
            $query->where('payment_method', WebOrder::ON_ACCOUNT)->orWhere('pay_status', WebOrder::PAY_PAID);
        })->where(function (Builder $query): void {
            $query->where('dropshipping', false)->orWhereHas('slip');
        });
    }

    /**
     * Orders that had a shipment or stayed behind at a pick.
     *
     * @param  Builder<WebOrder>  $query
     * @return Builder<WebOrder>
     */
    private static function touched(Builder $query): Builder
    {
        return $query->whereExists(fn (QueryBuilder $sub) => $sub->selectRaw('1')->from('web_order_shipments')->whereColumn('web_order_shipments.web_order_id', 'web_orders.id'))
            ->orWhereExists(fn (QueryBuilder $sub) => $sub->selectRaw('1')->from('web_order_backorder_log')->whereColumn('web_order_backorder_log.web_order_id', 'web_orders.id'));
    }

    private static function paidBack(WebOrder $order): bool
    {
        return $order->pay_status === WebOrder::PAY_PAID && PaidBack::state($order->id) !== null;
    }

    /** @param  bool  $paidBack  the whole payment went back; the lists left those orders out already */
    private static function brief(WebOrder $order, bool $paidBack = false): PickOrder
    {
        $lines = [];
        foreach ($order->lines as $line) {
            $lines[] = new PickOrderLine($line->id, $line->position, $line->article_id, $line->code, $line->base_code, $line->name, $line->unit, $line->qty, max(1, $line->stock_per));
        }
        $pickable = $order->status === WebOrder::NEW && ($order->payment_method === WebOrder::ON_ACCOUNT || $order->pay_status === WebOrder::PAY_PAID)
            && (! $order->dropshipping || $order->getAttribute('slip_exists') === true)
            && ! $paidBack;

        return new PickOrder(
            $order->id, $order->number, $pickable, $order->shipping_method, $order->customer_group,
            $order->created_at ?? now()->toImmutable(), $order->name, $order->email, $order->phone, $order->address, $lines, $order->allow_partial,
            $order->packing_slip_printed_at?->toImmutable(), $order->dropshipping,
            $order->picking_started_at, $order->picking_started_by, $order->picked_at,
        );
    }
}
