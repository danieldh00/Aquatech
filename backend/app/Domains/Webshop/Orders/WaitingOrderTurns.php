<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Articles\Composition\Compositions;
use App\Domains\Orderpick\Shipments;
use App\Domains\Purchasing\WaitingOrders;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Received goods go to the orders that wait for them before the shop can sell them (Melding: TAK-0543): the oldest order
 * that can be picked first, after the order the goods were bought for. An order on account whose hold ran out while it waited takes its turn too, and its hold
 * starts again.
 */
final class WaitingOrderTurns implements WaitingOrders
{
    /** Most orders looked at per receipt. */
    private const int LIMIT = 500;

    public function __construct(
        private readonly OrderStock $stock,
        private readonly OrderReservations $holds,
        private readonly Compositions $compositions,
    ) {}

    public function serve(array $received, ?string $firstOrderId = null): array
    {
        $articleIds = array_keys($received);
        // A received part serves the orders for the product that is made from it.
        $wantedIds = array_values(array_unique([...$articleIds, ...$this->compositions->composedOf($articleIds)]));
        if (! $this->query($wantedIds)->exists()) {
            return [];
        }

        return DB::transaction(function () use ($articleIds, $wantedIds, $received, $firstOrderId): array {
            // The orders first, then the stock: the same order as a shipment and a payment.
            $orders = $this->query($wantedIds)->when($firstOrderId, static fn (Builder $query, string $id): Builder => $query->orderByRaw('id = ? desc', [$id]))->orderBy('created_at')->orderBy('number')->limit(self::LIMIT)->lockForUpdate()->get();
            $this->stock->lock();
            $lines = WebOrderLine::query()->select(['id', 'web_order_id', 'article_id', 'qty', 'stock_per'])->whereIn('web_order_id', $orders->pluck('id'))->whereNotNull('article_id')->get();
            $shipped = Shipments::shippedPerLine(array_values($lines->map(static fn (WebOrderLine $line): string => $line->id)->all()));
            $open = [];
            foreach ($lines as $line) {
                $left = ($line->qty - ($shipped[$line->id] ?? 0)) * max(1, $line->stock_per);
                if ($left > 0) {
                    $articleId = (string) $line->article_id;
                    $open[$line->web_order_id][$articleId] = ($open[$line->web_order_id][$articleId] ?? 0) + $left;
                }
            }
            $numbers = [];
            $inTurn = [];
            $served = [];
            foreach ($orders as $order) {
                $wanted = $open[$order->id] ?? [];
                if (array_intersect_key($wanted, array_flip($wantedIds)) === []) {
                    continue;
                }
                $numbers[$order->id] = $order->number;
                $inTurn[$order->id] = $wanted;
                if (! $this->stock->topUp($order, $wanted, $order->reservation_released_at === null ? $articleIds : null)) {
                    continue;
                }
                $served[] = $order->id;
                if ($order->reserved_until !== null) {
                    // The goods are here now: the customer keeps them as long as with a new order.
                    $order->forceFill(['reserved_until' => $this->holds->accountHoldUntil(), 'reservation_released_at' => null])->save();
                }
            }
            $ready = [];
            foreach ($this->stock->completedBy($inTurn, $served, $received) as $orderId) {
                $ready[] = ['id' => $orderId, 'number' => $numbers[$orderId]];
            }

            return $ready;
        });
    }

    /**
     * @param  list<string>  $articleIds
     * @return Builder<WebOrder>
     */
    private function query(array $articleIds): Builder
    {
        return FulfilmentOrders::pickableQuery(WebOrder::query())->whereHas('lines', static fn (Builder $lines): Builder => $lines->whereIn('article_id', $articleIds));
    }
}
