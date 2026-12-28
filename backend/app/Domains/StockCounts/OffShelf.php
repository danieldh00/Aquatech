<?php

namespace App\Domains\StockCounts;

use App\Domains\Articles\Composition\Compositions;
use App\Domains\Orderpick\PickedGoods;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\ShelfGoods;
use App\Domains\Stock\StockLedger;
use App\Domains\WorkOrders\WorkOrderGoods;
use Carbon\CarbonImmutable;

/**
 * What was off the shelf but not booked yet when an article was counted (Melding: TAK-0520): material of a job without a
 * final nacalculatie and goods of an order being picked. They are booked off later by the nacalculatie or the shipment,
 * so the count may not book them off as missing.
 *
 * A composed product that still has to be made is fetched as its parts (ADR 0174), so it counts for the parts.
 *
 * @phpstan-type Goods array{type: 'job'|'order', id: string, number: string, quantity: int}
 * @phpstan-type Source array{type: 'job'|'order', id: string, number: string, at: \Closure(CarbonImmutable): int}
 */
final class OffShelf implements ShelfGoods
{
    public const string JOB = 'job';

    public const string ORDER = 'order';

    public function __construct(
        private readonly WorkOrderGoods $jobs,
        private readonly PickedGoods $orders,
        private readonly Compositions $compositions,
        private readonly StockLedger $ledger,
    ) {}

    public function now(array $articleIds): array
    {
        $now = CarbonImmutable::now();

        return array_filter($this->at(array_fill_keys($articleIds, $now), $now), static fn (array $goods): bool => $goods !== []);
    }

    public function counting(array $counts, ?string $exceptOrderId = null): array
    {
        $found = [];
        foreach ($this->now(array_map(strval(...), array_keys($counts))) as $articleId => $goods) {
            $others = array_values(array_filter($goods, static fn (array $item): bool => $item['type'] !== self::ORDER || $item['id'] !== $exceptOrderId));
            $applied = self::applied($others, $counts[$articleId]['counted'], $counts[$articleId]['on_hand']);
            if ($applied !== []) {
                $found[$articleId] = ['quantity' => self::total($applied), 'text' => implode(', ', array_map(
                    static fn (array $item): string => str_replace('.', ',', Quantity::format($item['quantity'])).' bij '.($item['type'] === self::JOB ? 'werkorder ' : 'order ').$item['number'],
                    $applied,
                ))];
            }
        }

        return $found;
    }

    /**
     * The goods per article at its own moment.
     *
     * @param  array<string, CarbonImmutable>  $moments  article id => moment of counting
     * @param  CarbonImmutable  $since  start of the count; no moment lies before it
     * @return array<string, list<Goods>>
     */
    public function at(array $moments, CarbonImmutable $since): array
    {
        if ($moments === []) {
            return [];
        }
        $articleIds = array_map(strval(...), array_keys($moments));
        $sources = $this->sources(array_values(array_unique([...$articleIds, ...$this->compositions->composedOf($articleIds)])), $since);
        $parts = $this->compositions->stockPartsOf(array_map(strval(...), array_keys($sources)));
        $madeOf = [];
        foreach ($parts as $composedId => $list) {
            foreach ($list as $part) {
                $madeOf[$part['article_id']][$composedId] = $part['quantity'];
            }
        }
        $stock = $this->ledger->snapshot(array_keys($parts));
        $moved = [];
        foreach ($this->ledger->movementsSince(array_keys($parts), $since) as $movement) {
            $moved[$movement['article_id']][] = $movement;
        }
        $assembledAt = static fn (string $composedId, CarbonImmutable $moment): int => max(0, ($stock[$composedId]['on_hand'] ?? 0)
            - array_sum(array_column(array_filter($moved[$composedId] ?? [], static fn (array $movement): bool => $movement['created_at']->greaterThan($moment)), 'quantity')));

        $goods = [];
        foreach ($moments as $articleId => $moment) {
            $own = self::takenAt($sources[$articleId] ?? [], $moment);
            $found = isset($parts[$articleId]) ? self::split($own, $assembledAt($articleId, $moment))['whole'] : $own;
            foreach ($madeOf[$articleId] ?? [] as $composedId => $perPiece) {
                foreach (self::split(self::takenAt($sources[$composedId], $moment), $assembledAt($composedId, $moment))['to_make'] as $item) {
                    $found[] = [...$item, 'quantity' => (int) round($item['quantity'] * $perPiece / Quantity::SCALE)];
                }
            }
            $goods[$articleId] = self::perDocument($found);
        }

        return $goods;
    }

    /**
     * The jobs and orders per article, with how much each had off the shelf at a moment.
     *
     * @param  list<string>  $articleIds
     * @return array<string, list<Source>>
     */
    private function sources(array $articleIds, CarbonImmutable $since): array
    {
        $sources = [];
        foreach ($this->jobs->of($articleIds, $since) as $job) {
            $sources[$job->articleId][] = ['type' => self::JOB, 'id' => $job->workOrderId, 'number' => $job->number, 'at' => $job->takenAt(...)];
        }
        foreach ($this->orders->of($articleIds, $since) as $order) {
            $sources[$order['article_id']][] = [
                'type' => self::ORDER, 'id' => $order['id'], 'number' => $order['number'],
                'at' => static fn (CarbonImmutable $moment): int => $order['started_at']->lessThanOrEqualTo($moment) && ($order['shipped_at'] === null || $order['shipped_at']->greaterThan($moment)) ? $order['quantity'] : 0,
            ];
        }

        return $sources;
    }

    /**
     * @param  list<Source>  $sources
     * @return list<Goods>
     */
    private static function takenAt(array $sources, CarbonImmutable $moment): array
    {
        $goods = [];
        foreach ($sources as $source) {
            $quantity = $source['at']($moment);
            if ($quantity > 0) {
                $goods[] = ['type' => $source['type'], 'id' => $source['id'], 'number' => $source['number'], 'quantity' => $quantity];
            }
        }

        return $goods;
    }

    /**
     * Splits the goods of a composed product: the assembled pieces go first, the rest is made from its parts.
     *
     * @param  list<Goods>  $goods
     * @return array{whole: list<Goods>, to_make: list<Goods>}
     */
    private static function split(array $goods, int $assembled): array
    {
        $whole = $toMake = [];
        foreach ($goods as $item) {
            $taken = min($item['quantity'], $assembled);
            $assembled -= $taken;
            $whole[] = [...$item, 'quantity' => $taken];
            $toMake[] = [...$item, 'quantity' => $item['quantity'] - $taken];
        }

        return ['whole' => $whole, 'to_make' => $toMake];
    }

    /**
     * One row per job or order: it may hold an article both loose and as a part.
     *
     * @param  list<Goods>  $goods
     * @return list<Goods>
     */
    private static function perDocument(array $goods): array
    {
        $rows = [];
        foreach ($goods as $item) {
            $key = $item['type'].$item['id'];
            $rows[$key] = [...$item, 'quantity' => ($rows[$key]['quantity'] ?? 0) + $item['quantity']];
        }

        return array_values(array_filter($rows, static fn (array $item): bool => $item['quantity'] > 0));
    }

    /**
     * Joins what was stored at the moment of counting with what is known now. A job follows its registrations (material
     * entered later with an earlier day of use counts too), unless it was cancelled or deleted since: its goods were off the
     * shelf when it was counted. An order keeps what was stored: cancelling the picking leaves no trace on it.
     *
     * @param  array<string, list<Goods>>  $now  article id => goods, from at()
     * @param  array<string, list<Goods>|null>  $stored  article id => goods; null = counted before they were stored
     * @return array<string, list<Goods>>
     */
    public function merge(array $now, array $stored): array
    {
        $jobIds = [];
        foreach ($stored as $goods) {
            foreach ($goods ?? [] as $item) {
                if ($item['type'] === self::JOB) {
                    $jobIds[$item['id']] = true;
                }
            }
        }
        $gone = array_flip($this->jobs->gone(array_map(strval(...), array_keys($jobIds))));
        foreach ($stored as $articleId => $goods) {
            if ($goods !== null) {
                $now[$articleId] = [
                    ...array_filter($now[$articleId] ?? [], static fn (array $item): bool => $item['type'] === self::JOB),
                    ...array_filter($goods, static fn (array $item): bool => $item['type'] === self::ORDER || isset($gone[$item['id']])),
                ];
            }
        }

        return array_map(array_values(...), $now);
    }

    /**
     * What of the goods counts for a counted quantity. A job is certain. For an order in picking nobody knows yet how much the
     * picker took, so it only explains what is missing and never makes the stock higher.
     *
     * @param  list<Goods>  $goods
     * @return list<Goods>
     */
    public static function applied(array $goods, int $counted, int $expected): array
    {
        $jobs = array_values(array_filter($goods, static fn (array $item): bool => $item['type'] === self::JOB));
        $missing = max(0, $expected - $counted - self::total($jobs));
        $applied = $jobs;
        foreach ($goods as $item) {
            if ($item['type'] === self::ORDER && ($quantity = min($item['quantity'], $missing)) > 0) {
                $applied[] = [...$item, 'quantity' => $quantity];
                $missing -= $quantity;
            }
        }

        return $applied;
    }

    /**
     * @param  list<Goods>  $goods
     */
    public static function total(array $goods): int
    {
        return array_sum(array_column($goods, 'quantity'));
    }
}
