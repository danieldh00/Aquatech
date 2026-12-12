<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Orderpick\OrderSource;
use App\Domains\Orderpick\PickOrder;
use App\Domains\Orderpick\PickOrderLine;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The webshop orders for the orderpick app (ADR 0055): only what is needed to pick, ship and label, never prices.
 * An order can be picked when it is new and either on account or paid online.
 */
final class FulfilmentOrders implements OrderSource
{
    private const array COLUMNS = ['id', 'number', 'status', 'payment_method', 'pay_status', 'shipping_method', 'customer_group', 'created_at', 'name', 'email', 'phone', 'address'];

    public function pickable(int $limit): array
    {
        $orders = self::pickableQuery(WebOrder::query())
            ->select(self::COLUMNS)
            ->with(['lines' => fn ($query) => $query->select(WebOrderLine::COLUMNS)])
            ->orderBy('created_at')->orderBy('number')
            ->limit($limit)
            ->get();

        return array_values(array_map(self::brief(...), $orders->all()));
    }

    public function find(string $id): ?PickOrder
    {
        $order = WebOrder::query()->select(self::COLUMNS)->with(['lines' => fn ($query) => $query->select(WebOrderLine::COLUMNS)])->find($id);

        return $order === null ? null : self::brief($order);
    }

    public function lockForShipping(string $id): ?PickOrder
    {
        $order = WebOrder::query()->select(self::COLUMNS)->lockForUpdate()->find($id);
        if ($order === null) {
            return null;
        }
        $order->setRelation('lines', WebOrderLine::query()->select(WebOrderLine::COLUMNS)->where('web_order_id', $order->id)->orderBy('position')->get());

        return self::brief($order);
    }

    public function markShipped(string $id): bool
    {
        return DB::table('web_orders')
            ->where('id', $id)
            ->where('tenant_id', app(Tenancy::class)->id())
            ->where('status', WebOrder::NEW)
            ->update(['status' => WebOrder::SHIPPED, 'updated_at' => now()]) === 1;
    }

    /**
     * @param  Builder<WebOrder>  $query
     * @return Builder<WebOrder>
     */
    private static function pickableQuery(Builder $query): Builder
    {
        return $query->where('status', WebOrder::NEW)->where(function (Builder $query): void {
            $query->where('payment_method', WebOrder::ON_ACCOUNT)->orWhere('pay_status', WebOrder::PAY_PAID);
        });
    }

    private static function brief(WebOrder $order): PickOrder
    {
        $lines = [];
        foreach ($order->lines as $line) {
            $lines[] = new PickOrderLine($line->id, $line->position, $line->article_id, $line->code, $line->base_code, $line->name, $line->unit, $line->qty, max(1, $line->stock_per));
        }
        $pickable = $order->status === WebOrder::NEW && ($order->payment_method === WebOrder::ON_ACCOUNT || $order->pay_status === WebOrder::PAY_PAID);

        return new PickOrder(
            $order->id, $order->number, $pickable, $order->shipping_method, $order->customer_group,
            $order->created_at ?? now()->toImmutable(), $order->name, $order->email, $order->phone, $order->address, $lines,
        );
    }
}
