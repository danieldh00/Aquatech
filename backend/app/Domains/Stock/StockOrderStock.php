<?php

namespace App\Domains\Stock;

use App\Domains\Webshop\Orders\OrderRefused;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\WebOrder;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

/**
 * The reservations of webshop orders (ADR 0046, 0032). A new order holds its articles in the base unit until it is
 * shipped, cancelled or its online payment expires. Placing runs inside the transaction of the order, so a refusal
 * here undoes the whole order. Reserving is serialised per organisation: two orders for the last item never both fit.
 */
final class StockOrderStock implements OrderStock
{
    public function __construct(
        private readonly Reservations $reservations,
        private readonly StockDirectory $stock,
        private readonly Tenancy $tenancy,
    ) {}

    /**
     * @param  list<array{article_id: string, qty: int}>  $lines  quantities in whole base units
     *
     * @throws OrderRefused when an article has less free stock than asked
     */
    public function reserve(WebOrder $order, array $lines): void
    {
        $wanted = [];
        foreach ($lines as $line) {
            $wanted[$line['article_id']] = ($wanted[$line['article_id']] ?? 0) + $line['qty'];
        }
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['stock_reserve:'.$this->tenancy->id()]);
        $free = $this->stock->available(array_keys($wanted));
        $short = array_keys(array_filter($wanted, static fn (int $qty, string $articleId): bool => $qty > ($free[$articleId] ?? 0), ARRAY_FILTER_USE_BOTH));
        if ($short !== []) {
            throw new OrderRefused(409, 'cart_not_orderable', ['short' => $short]);
        }
        $this->reservations->replace(Reservations::WEB_ORDER, $order->id, array_map(static fn (int $qty): int => $qty * Quantity::SCALE, $wanted));
    }

    public function reserveAvailable(WebOrder $order, array $lines): array
    {
        $wanted = [];
        foreach ($lines as $line) {
            $wanted[$line['article_id']] = ($wanted[$line['article_id']] ?? 0) + $line['qty'];
        }
        if ($wanted === []) {
            return [];
        }
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['stock_reserve:'.$this->tenancy->id()]);
        $free = $this->stock->available(array_keys($wanted));
        $reserve = [];
        $short = [];
        foreach ($wanted as $articleId => $qty) {
            $reserved = max(0, min($qty, $free[$articleId] ?? 0));
            $reserve[$articleId] = $reserved * Quantity::SCALE;
            if ($reserved < $qty) {
                $short[] = ['article_id' => $articleId, 'wanted' => $qty, 'reserved' => $reserved];
            }
        }
        $this->reservations->replace(Reservations::WEB_ORDER, $order->id, $reserve);

        return $short;
    }

    public function release(WebOrder $order): void
    {
        $this->reservations->release(Reservations::WEB_ORDER, $order->id);
    }
}
