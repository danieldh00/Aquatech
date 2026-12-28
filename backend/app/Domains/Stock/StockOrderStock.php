<?php

namespace App\Domains\Stock;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Articles\Composition\Compositions;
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
        private readonly StockLedger $ledger,
        private readonly StockDirectory $stock,
        private readonly Tenancy $tenancy,
        private readonly Compositions $compositions,
        private readonly ArticleDirectory $articles,
    ) {}

    /**
     * @param  list<array{article_id: string, qty: int}>  $lines  quantities in whole base units
     *
     * @throws OrderRefused when an article has less free stock than asked
     */
    public function reserve(WebOrder $order, array $lines): void
    {
        $wanted = $this->perArticle(array_map(static fn (array $line): array => [$line['article_id'], $line['qty']], $lines));
        $this->lock();
        $given = $this->stock->budget(array_keys($wanted))->takeAll($wanted);
        $short = array_keys(array_filter($wanted, static fn (int $qty, string $articleId): bool => $qty > ($given[$articleId] ?? 0), ARRAY_FILTER_USE_BOTH));
        if ($short !== []) {
            throw new OrderRefused(409, 'cart_not_orderable', ['short' => $short]);
        }
        $this->reservations->replace(Reservations::WEB_ORDER, $order->id, array_map(static fn (int $qty): int => $qty * Quantity::SCALE, $wanted));
    }

    public function lock(): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['stock_reserve:'.$this->tenancy->id()]);
    }

    public function reserveAvailable(WebOrder $order, array $lines): array
    {
        $wanted = $this->perArticle(array_map(static fn (array $line): array => [$line['article_id'], $line['qty']], $lines));
        $this->lock();
        $given = $this->stock->budget(array_keys($wanted))->takeAll($wanted);
        $composed = $this->compositions->stockPartsOf(array_keys($wanted));
        $reserve = [];
        $short = [];
        foreach ($wanted as $articleId => $qty) {
            $reserved = $given[$articleId] ?? 0;
            // A composed product is reserved in full: what is not assembled holds its parts, also when those still have to
            // be bought, so the purchase proposal sees them (ADR 0174).
            $reserve[$articleId] = (isset($composed[$articleId]) ? $qty : $reserved) * Quantity::SCALE;
            if ($reserved < $qty) {
                $short[] = ['article_id' => $articleId, 'wanted' => $qty, 'reserved' => $reserved];
            }
        }
        $this->reservations->replace(Reservations::WEB_ORDER, $order->id, $reserve);

        return $short;
    }

    public function topUp(array $open, array $released, array $articleIds): array
    {
        $all = array_values(array_unique(array_merge(...array_values(array_map(array_keys(...), $open)))));
        $tracked = array_diff_key(array_flip($all), array_flip($this->ledger->untracked($all)));
        $composed = $this->compositions->stockPartsOf(array_keys($tracked));
        $free = $this->stock->free(array_values(array_unique([...array_keys($tracked), ...array_column(array_merge(...array_values($composed)), 'article_id')])));
        $held = $this->reservations->perOwner(Reservations::WEB_ORDER, array_keys($open));
        $released = array_flip($released);
        $received = array_flip($articleIds);
        $more = [];
        foreach ($open as $orderId => $articles) {
            $wanted = array_intersect_key($articles, $tracked);
            $plain = array_diff_key(isset($released[$orderId]) ? $wanted : array_intersect_key($wanted, $received), $composed);
            $gets = [];
            foreach ($plain as $articleId => $pieces) {
                $given = min($pieces - intdiv($held[$orderId][$articleId] ?? 0, Quantity::SCALE), intdiv(max(0, $free[$articleId] ?? 0), Quantity::SCALE));
                if ($given > 0) {
                    $gets[$articleId] = $given * Quantity::SCALE;
                    $free[$articleId] = ($free[$articleId] ?? 0) - $gets[$articleId];
                }
            }
            // An order that holds nothing any more asks for its composed products again, in full (as in reserveAvailable).
            if (isset($released[$orderId]) && ($gets !== [] || $plain === [])) {
                foreach (array_intersect_key($wanted, $composed) as $articleId => $pieces) {
                    $asks = $pieces * Quantity::SCALE - ($held[$orderId][$articleId] ?? 0);
                    if ($asks <= 0) {
                        continue;
                    }
                    $gets[$articleId] = $asks;
                    // What is not assembled holds its parts, so the next order cannot have those (ComponentDemand).
                    $before = $free[$articleId] ?? 0;
                    $free[$articleId] = $before - $asks;
                    $toMake = max(0, -$free[$articleId]) - max(0, -$before);
                    foreach ($composed[$articleId] as $part) {
                        $free[$part['article_id']] = ($free[$part['article_id']] ?? 0) - intdiv($toMake * $part['quantity'], Quantity::SCALE);
                    }
                }
            }
            if ($gets !== []) {
                $more[$orderId] = $gets;
            }
        }
        $this->reservations->add(Reservations::WEB_ORDER, $more);

        return array_keys($more);
    }

    public function completedBy(array $open, array $served, array $received): array
    {
        $articleIds = array_values(array_unique(array_merge(...array_values(array_map(array_keys(...), $open)))));
        $untracked = array_flip($this->ledger->untracked($articleIds));
        $parts = $this->compositions->stockPartsOf($articleIds);
        $free = $this->stock->free(array_values(array_unique([...$articleIds, ...array_column(array_merge(...array_values($parts)), 'article_id')])));
        $held = $this->reservations->perOwner(Reservations::WEB_ORDER, array_keys($open));
        $completed = [];
        foreach ($open as $orderId => $articles) {
            $new = in_array($orderId, $served, true);
            $takes = [];
            foreach (array_diff_key($articles, $untracked) as $articleId => $pieces) {
                $missing = $pieces * Quantity::SCALE - ($held[$orderId][$articleId] ?? 0);
                if (! isset($parts[$articleId])) {
                    if ($missing > max(0, $free[$articleId] ?? 0)) {
                        continue 2;
                    }
                    $takes[$articleId] = max(0, $missing);

                    continue;
                }
                if ($missing > 0) {
                    continue 2;
                }
                foreach ($parts[$articleId] as $part) {
                    $left = $free[$part['article_id']] ?? 0;
                    if ($left < 0) {
                        // Somebody comes short on this part; who that is, is not known here, so nothing is promised.
                        continue 3;
                    }
                    $new = $new || $left < Quantity::parse($received[$part['article_id']] ?? '0');
                }
            }
            // What this order still takes from the shelf is not there for the next one.
            foreach ($takes as $articleId => $quantity) {
                $free[$articleId] = ($free[$articleId] ?? 0) - $quantity;
            }
            if ($new) {
                $completed[] = $orderId;
            }
        }

        return $completed;
    }

    public function issueFractions(WebOrder $order, array $lines): void
    {
        $wanted = $this->perArticle(array_map(static fn (array $line): array => [$line['article_id'], $line['hundredths']], $lines));
        // Making pieces books their parts too: lock those rows in a fixed order.
        $this->ledger->lockArticles(array_keys($this->compositions->stockPartsOf(array_keys($wanted))));
        foreach ($wanted as $articleId => $hundredths) {
            try {
                $this->ledger->book($articleId, -$hundredths * intdiv(Quantity::SCALE, 100), StockMovement::ISSUE, self::fractionSource($order), 'Offerte '.$order->number, null);
            } catch (StockException) {
                // An archived article or a group has no stock to book off; the quote is accepted all the same.
            }
        }
    }

    public function release(WebOrder $order): void
    {
        $this->reservations->release(Reservations::WEB_ORDER, $order->id);
    }

    public function returnFractions(WebOrder $order): void
    {
        $booked = StockMovement::query()->where('source', self::fractionSource($order))->where('kind', '<>', StockMovement::ASSEMBLY)->groupBy('article_id')
            ->selectRaw('article_id, sum(quantity) as moved')->get();
        foreach ($booked as $row) {
            $sum = $row->getAttribute('moved');
            $article = $row->getAttribute('article_id');
            $moved = is_numeric($sum) ? Quantity::parse((string) $sum) : 0;
            if ($moved < 0 && is_string($article)) {
                $this->takeBack($article, -$moved, $order);
            }
        }
    }

    /** Books what left for the order back in, also when the article was archived meanwhile: cancelling must stay possible. */
    private function takeBack(string $articleId, int $quantity, WebOrder $order): void
    {
        $article = $this->articles->find($articleId);
        if ($article !== null) {
            DB::transaction(fn (): string => $this->ledger->bookFor([...$article, 'archived' => false], $quantity, StockMovement::RETURN, self::fractionSource($order), 'Order geannuleerd '.$order->number, null));
        }
    }

    /**
     * The total per article, without the articles whose stock is not kept: those are never short, reserved or booked.
     *
     * @param  list<array{string, int}>  $quantities  article id and quantity
     * @return array<string, int>
     */
    private function perArticle(array $quantities): array
    {
        $totals = [];
        foreach ($quantities as [$articleId, $quantity]) {
            $totals[$articleId] = ($totals[$articleId] ?? 0) + $quantity;
        }

        return array_diff_key($totals, array_flip($this->ledger->untracked(array_keys($totals))));
    }

    public function issuedFractions(array $orderNumbers): array
    {
        if ($orderNumbers === []) {
            return [];
        }
        $out = [];
        // Making a composed product for the order is not a delivery: only the product itself is (Melding: TAK-0373).
        foreach (StockMovement::query()->whereIn('source', array_map(self::fractionSourceOf(...), $orderNumbers))->where('kind', '<>', StockMovement::ASSEMBLY)->groupBy('source', 'article_id')->selectRaw('source, article_id, sum(quantity) as moved')->get() as $row) {
            $sum = $row->getAttribute('moved');
            $source = $row->getAttribute('source');
            $article = $row->getAttribute('article_id');
            $off = is_numeric($sum) ? -Quantity::parse((string) $sum) : 0;
            if ($off > 0 && is_string($source) && is_string($article)) {
                $out[substr($source, strlen(self::fractionSourceOf('')))][$article] = intdiv($off, intdiv(Quantity::SCALE, 100));
            }
        }

        return $out;
    }

    /** Source of the movements of the fractional quote lines of an order. */
    private static function fractionSource(WebOrder $order): string
    {
        return self::fractionSourceOf($order->number);
    }

    private static function fractionSourceOf(string $orderNumber): string
    {
        return 'offerte-order:'.$orderNumber;
    }
}
