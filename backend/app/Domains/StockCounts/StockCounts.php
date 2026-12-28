<?php

namespace App\Domains\StockCounts;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\CostLayers;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockDirectory;
use App\Domains\Stock\StockException;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockMovement;
use App\Domains\Stock\WarehouseLocations;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * Stock counts (ADR 0030, as in the old application). A count freezes the list on a reference date with the expected
 * quantity and the price per unit (FIFO average, else the purchase price, else unknown: never guessed). Counters count
 * blind. The difference is counted − the stock at the moment of counting (expected + movements since freezing up to
 * then), so a pick or receipt during counting never gives a false difference. Goods that were off the shelf for a job or an
 * order but not booked yet (OffShelf) count as present. An article whose stock was set right in another way after it was
 * counted has no difference left. Closing books every difference as a `telling` movement in one
 * transaction and locks the count.
 *
 * @phpstan-import-type Goods from OffShelf
 *
 * @phpstan-type Line array{id: string, article_id: string, code: string, name: string, unit: string, ean: string, location: string, expected_qty: int, unit_cost_cents: int|null, cost_source: string, counted_qty: int|null, counted_at: CarbonImmutable|null, counted_by: string, status: string, resolution: string|null, expected_at_count: int|null, moved_since: int|null, off_shelf: list<Goods>, off_shelf_qty: int, corrected: bool, difference: int|null, difference_cents: int, value_before_cents: int, value_counted_cents: int, recount_needed: bool}
 */
final class StockCounts
{
    public const int MAX_LINES = 20000;

    public const int MAX_LOCATIONS = 200;

    /** How many uncounted lines the closing window names. */
    private const int LARGEST = 10;

    /** Resolution of a line whose stock was set right in another way after it was counted (Melding: TAK-0530, D-051). */
    private const string CORRECTED = 'nageteld';

    private const string UNIQUE_VIOLATION = '23505';

    public function __construct(
        private readonly ArticleDirectory $articles,
        private readonly StockLedger $ledger,
        private readonly StockDirectory $stock,
        private readonly CostLayers $layers,
        private readonly OffShelf $offShelf,
        private readonly WarehouseLocations $warehouse,
    ) {}

    /**
     * The counts behind the sources of stock movements (Melding: TAK-0543).
     *
     * @param  list<string>  $numbers
     * @return array<string, string> id by number
     */
    public function idsByNumber(array $numbers): array
    {
        $ids = [];
        foreach ($numbers === [] ? [] : StockCount::query()->select(['id', 'number'])->whereIn('number', $numbers)->get() as $count) {
            $ids[$count->number] = $count->id;
        }

        return $ids;
    }

    /**
     * The locations a count can be limited to, with the number of articles that would be on its list, in walking order and
     * then by code; '' = articles without a location (last).
     *
     * @return list<array{location: string, articles: int}>
     */
    public function locations(): array
    {
        $articles = $this->articles->countable($this->stock->notZero());
        $snapshot = $this->ledger->snapshot(array_column($articles, 'id'));
        $rows = [];
        foreach ($articles as $article) {
            $location = $snapshot[$article['id']]['location'] ?? '';
            $key = self::locationKey($location);
            $rows[$key] ??= ['location' => trim($location), 'articles' => 0];
            $rows[$key]['articles']++;
        }
        $route = $this->warehouse->routeOrder();
        uksort($rows, static fn (string|int $left, string|int $right): int => [$left === '', $route[$left] ?? PHP_INT_MAX] <=> [$right === '', $route[$right] ?? PHP_INT_MAX] ?: strnatcmp((string) $left, (string) $right));

        return array_values($rows);
    }

    /** Capitals and spaces around it do not make another location, as in the list of locations. */
    private static function locationKey(string $location): string
    {
        return mb_strtolower(trim($location));
    }

    /**
     * Starts a count: freezes the list with the expected quantities and the price per unit.
     *
     * @param  list<string>  $locations  empty = all, '' = articles without a location (an interim count may choose locations)
     * @param  list<string>  $categoryIds  empty = all; else only articles of these categories and below (an interim count)
     *
     * @throws CountConflict
     */
    public function start(string $kind, CarbonImmutable $referenceDate, array $locations, int $thresholdCents, int $thresholdPct, string $note, User $actor, array $categoryIds = [], ?string $supplierId = null): StockCount
    {
        return DB::transaction(function () use ($kind, $referenceDate, $locations, $thresholdCents, $thresholdPct, $note, $actor, $categoryIds, $supplierId): StockCount {
            // Two starts at the same moment wait for each other: the open-count check and the number stay unique.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['stock-count-start:'.$actor->tenant_id]);
            $open = StockCount::query()->select(['number'])->where('status', StockCount::COUNTING)->first();
            if ($open !== null) {
                throw new CountConflict(CountText::get('count_open', ['number' => $open->number]), 'count_open');
            }
            $year = $referenceDate->year;
            if ($kind === StockCount::YEAR) {
                $done = StockCount::query()->select(['number'])->where('kind', StockCount::YEAR)->where('status', StockCount::CLOSED)->where('reference_year', $year)->first();
                if ($done !== null) {
                    throw new CountConflict(CountText::get('year_done', ['year' => $year, 'number' => $done->number]), 'year_done');
                }
            }
            $articles = $this->articles->countable($this->stock->notZero());
            // The stock rows stay locked until the count is stored: a booking is either in the snapshot or counts as moved since.
            $this->ledger->lockArticles(array_map(static fn (array $article): string => $article['id'], $articles));
            $snapshot = $this->ledger->snapshot(array_map(static fn (array $article): string => $article['id'], $articles));
            if ($locations !== []) {
                $perLocation = [];
                foreach ($articles as $article) {
                    $perLocation[self::locationKey($snapshot[$article['id']]['location'] ?? '')][] = $article;
                }
                $chosen = array_values(array_unique(array_map(self::locationKey(...), $locations)));
                $unknown = array_filter($locations, static fn (string $location): bool => ! isset($perLocation[self::locationKey($location)]));
                if ($unknown !== []) {
                    // Never left out silently: whoever counts would miss it (Melding: TAK-0543).
                    throw new CountConflict(CountText::get('unknown_locations', ['locations' => implode(', ', array_map(static fn (string $location): string => $location === '' ? CountText::get('no_location') : $location, $unknown))]), 'unknown_locations');
                }
                $articles = array_merge(...array_map(static fn (string|int $key): array => $perLocation[$key], $chosen));
                usort($articles, static fn (array $left, array $right): int => strcmp($left['code'], $right['code']));
            }
            if ($categoryIds !== [] || $supplierId !== null) {
                $allowed = array_flip($this->articles->idsOf($categoryIds, $supplierId));
                $articles = array_values(array_filter($articles, static fn (array $article): bool => isset($allowed[$article['id']])));
            }
            if ($articles === []) {
                throw new CountConflict(CountText::get('empty'), 'empty');
            }
            if (count($articles) > self::MAX_LINES) {
                throw new CountConflict(CountText::get('too_large', ['max' => self::MAX_LINES]), 'too_large');
            }
            $now = CarbonImmutable::now();
            $count = StockCount::query()->create([
                'number' => $this->nextNumber($year),
                'kind' => $kind,
                'status' => StockCount::COUNTING,
                'reference_date' => $referenceDate->toDateString(),
                'reference_year' => $year,
                'frozen_at' => $now,
                'locations' => $locations,
                'threshold_cents' => $thresholdCents,
                'threshold_pct' => $thresholdPct,
                'note' => $note,
                'summary' => [],
                'created_by' => $actor->id,
                'created_by_name' => mb_substr($actor->name, 0, 120),
            ]);
            $averages = $this->layers->averages(array_map(static fn (array $article): string => $article['id'], $articles));
            $tenantId = $count->tenant_id;
            foreach (array_chunk($articles, 500) as $chunk) {
                $rows = [];
                foreach ($chunk as $article) {
                    [$cost, $source] = isset($averages[$article['id']]) ? [$averages[$article['id']], 'fifo']
                        : ($article['cost_price_cents'] !== null ? [$article['cost_price_cents'], 'inkoopprijs'] : [null, 'onbekend']);
                    $rows[] = [
                        'id' => (string) Str::uuid7(),
                        'tenant_id' => $tenantId,
                        'count_id' => $count->id,
                        'article_id' => $article['id'],
                        'code' => $article['code'],
                        'name' => mb_substr($article['name'], 0, 200),
                        'unit' => $article['unit'],
                        'ean' => $article['ean'] ?? '',
                        'location' => $snapshot[$article['id']]['location'] ?? '',
                        'expected_qty' => Quantity::forDatabase($snapshot[$article['id']]['on_hand'] ?? 0),
                        'unit_cost_cents' => $cost,
                        'cost_source' => $source,
                    ];
                }
                StockCountLine::query()->insert($rows);
            }
            // Times are stored per second: keep the lock until the next one, so a later booking always lies after the freeze.
            Sleep::until($now->startOfSecond()->addSecond());

            return $count;
        });
    }

    /**
     * The lines of a count with difference, value and whether they must be recounted. For a running count the
     * difference is computed live from the movements since freezing; for a closed count it is as stored.
     *
     * @param  Collection<int, StockCountLine>  $rows
     * @return list<Line>
     */
    public function compute(StockCount $count, Collection $rows): array
    {
        $running = $count->status === StockCount::COUNTING;
        /** @var array<string, list<array{quantity: int, created_at: CarbonImmutable, corrects: bool}>> $moved */
        $moved = [];
        if ($running) {
            $countedIds = $rows->filter(static fn (StockCountLine $line): bool => $line->counted_at !== null)->map(static fn (StockCountLine $line): string => $line->article_id)->all();
            foreach ($this->ledger->movementsSince(array_values($countedIds), $count->frozen_at) as $movement) {
                $moved[$movement['article_id']][] = ['quantity' => $movement['quantity'], 'created_at' => $movement['created_at'], 'corrects' => self::setsStock($movement['kind'], $movement['source'])];
            }
        }
        $offShelf = $running ? $this->offShelfNow($count, $rows) : [];
        $lines = [];
        foreach ($rows as $row) {
            $counted = Quantity::fromDatabase($row->counted_qty);
            $expected = Quantity::parse($row->expected_qty);
            $expectedAtCount = Quantity::fromDatabase($row->expected_at_count);
            $movedSince = Quantity::fromDatabase($row->moved_since);
            $difference = Quantity::fromDatabase($row->difference);
            $goods = $running ? ($offShelf[$row->article_id] ?? []) : ($row->off_shelf ?? []);
            $corrected = ! $running && $row->resolution === self::CORRECTED;
            if ($running) {
                $expectedAtCount = $movedSince = $difference = null;
                if ($counted !== null && $row->counted_at !== null) {
                    $countedAt = $row->counted_at;
                    $movedSince = array_sum(array_map(
                        static fn (array $movement): int => $movement['quantity'],
                        array_filter($moved[$row->article_id] ?? [], static fn (array $movement): bool => $movement['created_at']->lessThanOrEqualTo($countedAt)),
                    ));
                    $expectedAtCount = $expected + $movedSince;
                    $goods = OffShelf::applied($goods, $counted, $expectedAtCount);
                    $corrected = array_any($moved[$row->article_id] ?? [], static fn (array $movement): bool => $movement['corrects'] && $movement['created_at']->greaterThan($countedAt));
                    $difference = $corrected ? 0 : $counted + OffShelf::total($goods) - $expectedAtCount;
                }
            }
            $offShelfQty = OffShelf::total($goods);
            $cost = $row->unit_cost_cents;
            $differenceCents = $difference === null || $cost === null ? 0 : Quantity::valueCents($difference, $cost);
            $lines[] = [
                'id' => $row->id,
                'article_id' => $row->article_id,
                'code' => $row->code,
                'name' => $row->name,
                'unit' => $row->unit,
                'ean' => $row->ean,
                'location' => $row->location,
                'expected_qty' => $expected,
                'unit_cost_cents' => $cost,
                'cost_source' => $row->cost_source,
                'counted_qty' => $counted,
                'counted_at' => $row->counted_at,
                'counted_by' => $row->counted_by_name,
                'status' => $row->status,
                'resolution' => $row->resolution,
                'expected_at_count' => $expectedAtCount,
                'moved_since' => $movedSince,
                'off_shelf' => $goods,
                'off_shelf_qty' => $offShelfQty,
                'corrected' => $corrected,
                'difference' => $difference,
                'difference_cents' => $differenceCents,
                'value_before_cents' => $cost === null ? 0 : Quantity::valueCents($expected, $cost),
                'value_counted_cents' => $counted === null || $cost === null ? 0 : Quantity::valueCents($counted + $offShelfQty, $cost),
                'recount_needed' => $running && $difference !== null && $this->exceeds($count, $difference, $differenceCents, (int) $expectedAtCount),
            ];
        }

        return $lines;
    }

    /**
     * Whether a movement set the stock to what lay on the shelf: a count outside this screen, or a picker who chose "Voorraad
     * klopte niet". It booked the difference of an earlier count already. An ordinary correction (breakage) is a movement.
     */
    private static function setsStock(string $kind, string $source): bool
    {
        return $kind === StockMovement::COUNT || ($kind === StockMovement::CORRECTION && str_starts_with($source, StockMovement::PICKER_SOURCE));
    }

    /**
     * What is off the shelf per article of a running count: at the moment it was counted, or now when it was not.
     *
     * @param  Collection<int, StockCountLine>  $rows
     * @return array<string, list<Goods>>
     */
    private function offShelfNow(StockCount $count, Collection $rows): array
    {
        $now = CarbonImmutable::now();
        $moments = $stored = [];
        foreach ($rows as $row) {
            $moments[$row->article_id] = $row->counted_at ?? $now;
            if ($row->counted_at !== null) {
                $stored[$row->article_id] = $row->off_shelf;
            }
        }

        return $this->offShelf->merge($this->offShelf->at($moments, $count->frozen_at), $stored);
    }

    /**
     * Totals over computed lines.
     *
     * @param  list<Line>  $lines
     * @return array<string, int>
     */
    public function totals(array $lines): array
    {
        $totals = ['lines' => count($lines), 'counted' => 0, 'open' => 0, 'recount' => 0, 'with_difference' => 0, 'recount_needed' => 0,
            'value_before_cents' => 0, 'value_counted_cents' => 0, 'difference_cents' => 0, 'no_cost_lines' => 0];
        foreach ($lines as $line) {
            match ($line['status']) {
                StockCountLine::COUNTED => $totals['counted']++,
                StockCountLine::RECOUNT => $totals['recount']++,
                default => $totals['open']++,
            };
            if ($line['difference'] !== null && $line['difference'] !== 0) {
                $totals['with_difference']++;
            }
            if ($line['recount_needed']) {
                $totals['recount_needed']++;
            }
            $totals['value_before_cents'] += $line['value_before_cents'];
            if ($line['counted_qty'] !== null) {
                $totals['value_counted_cents'] += $line['value_counted_cents'];
                $totals['difference_cents'] += $line['difference_cents'];
            }
            if ($line['unit_cost_cents'] === null) {
                $totals['no_cost_lines']++;
            }
        }

        return $totals;
    }

    /**
     * Records a counted quantity. The same client key never counts twice (a repeated tap or an old queue); a line may be
     * counted again, the last count applies and every input is kept. The moment of counting may come from the screen
     * (offline), bounded between freezing and now.
     *
     * @throws CountConflict
     */
    public function record(StockCount $count, StockCountLine $line, int $quantity, string $clientId, ?CarbonImmutable $countedAt, User $actor): StockCountLine
    {
        try {
            return DB::transaction(function () use ($count, $line, $quantity, $clientId, $countedAt, $actor): StockCountLine {
                $earlier = StockCountEntry::query()->select(['line_id'])->where('client_id', $clientId)->first();
                if ($earlier !== null) {
                    if ($earlier->line_id !== $line->id) {
                        throw new CountConflict(CountText::get('client_used'), 'client_id_used');
                    }

                    return $line->refresh();
                }
                $current = StockCount::query()->select(['id', 'status', 'frozen_at'])->whereKey($count->id)->lockForUpdate()->firstOrFail();
                if ($current->status !== StockCount::COUNTING) {
                    throw new CountConflict(CountText::get('not_running'), 'closed');
                }
                $now = CarbonImmutable::now();
                $moment = $countedAt === null ? $now : $countedAt->max($current->frozen_at)->min($now);
                StockCountEntry::query()->create([
                    'count_id' => $count->id,
                    'line_id' => $line->id,
                    'client_id' => $clientId,
                    'quantity' => Quantity::forDatabase($quantity),
                    'counted_at' => $moment,
                    'user_id' => $actor->id,
                    'user_name' => mb_substr($actor->name, 0, 120),
                ]);
                $offShelf = $this->offShelf->at([$line->article_id => $moment], $current->frozen_at)[$line->article_id] ?? [];
                // A count from an offline device may arrive after a newer one: it is kept as an entry, the newer one applies.
                StockCountLine::query()->whereKey($line->id)->where(static fn (Builder $query) => $query->whereNull('counted_at')->orWhere('counted_at', '<=', $moment))->update([
                    'counted_qty' => Quantity::forDatabase($quantity),
                    'counted_at' => $moment,
                    'counted_by' => $actor->id,
                    'counted_by_name' => mb_substr($actor->name, 0, 120),
                    'status' => StockCountLine::COUNTED,
                    'off_shelf' => json_encode($offShelf, JSON_THROW_ON_ERROR),
                ]);

                return $line->refresh();
            });
        } catch (QueryException $error) {
            if ($error->getCode() === self::UNIQUE_VIOLATION) {
                throw new CountConflict(CountText::get('client_used'), 'client_id_used');
            }
            throw $error;
        }
    }

    /**
     * Marks counted lines for recounting: the given ones, or all above the threshold. Returns how many.
     *
     * @param  list<string>  $lineIds
     *
     * @throws CountConflict
     */
    public function recount(StockCount $count, array $lineIds, bool $overThreshold): int
    {
        if ($count->status !== StockCount::COUNTING) {
            throw new CountConflict(CountText::get('not_running'), 'closed');
        }
        $counted = $count->lines()->where('status', StockCountLine::COUNTED)->get();
        $chosen = $overThreshold
            ? array_values(array_map(static fn (array $line): string => $line['id'], array_filter($this->compute($count, $counted), static fn (array $line): bool => $line['recount_needed'])))
            : array_values(array_intersect($lineIds, $counted->modelKeys()));
        if ($chosen === []) {
            return 0;
        }

        return $count->lines()->whereIn('id', $chosen)->where('status', StockCountLine::COUNTED)->update(['status' => StockCountLine::RECOUNT]);
    }

    /**
     * Closes a count: validates first, computes the differences against the stock at the moment of counting, books
     * them and locks the count. All or nothing. Lines not counted need a choice ($open: nul or ongewijzigd); lines
     * still to recount need $acceptRecounts (the earlier quantity then applies).
     *
     * @throws CountConflict
     */
    public function close(StockCount $count, ?string $open, bool $acceptRecounts, User $actor): StockCount
    {
        try {
            return DB::transaction(function () use ($count, $open, $acceptRecounts, $actor): StockCount {
                $current = StockCount::query()->whereKey($count->id)->lockForUpdate()->firstOrFail();
                if ($current->status !== StockCount::COUNTING) {
                    throw new CountConflict(CountText::get('not_running'), 'closed');
                }
                $rows = $current->lines()->orderBy('location')->orderBy('code')->get();
                // Lock the stock rows before reading anything: a booking that commits now is visible in the movements.
                $this->ledger->lockArticles(array_values($rows->map(static fn (StockCountLine $line): string => $line->article_id)->all()));
                $computed = $this->compute($current, $rows);
                $untouched = array_values(array_filter($computed, static fn (array $line): bool => $line['counted_qty'] === null));
                $pending = array_values(array_filter($computed, static fn (array $line): bool => $line['status'] === StockCountLine::RECOUNT));
                if ($untouched !== [] && ! in_array($open, ['nul', 'ongewijzigd'], true)) {
                    throw new CountConflict(CountText::get('open_lines', ['open' => count($untouched)]), 'open_lines');
                }
                if ($pending !== [] && ! $acceptRecounts) {
                    throw new CountConflict(CountText::get('recount_open', ['recount' => count($pending)]), 'recount_open');
                }
                $sinceFreeze = $this->movedSinceFreeze($current, $untouched);
                $articles = $this->articles->byIds(array_map(static fn (array $line): string => $line['article_id'], $computed));
                $note = CountText::get('note', ['number' => $current->number, 'date' => $current->reference_date->format('d-m-Y')]);
                $booked = 0;
                $bookedCents = 0;
                foreach ($computed as $line) {
                    $counted = $line['counted_qty'];
                    $resolution = $line['corrected'] ? self::CORRECTED : 'geteld';
                    $expectedAtCount = $line['expected_at_count'];
                    $movedSince = $line['moved_since'];
                    $difference = $line['difference'];
                    $goods = $line['off_shelf'];
                    if ($counted === null) {
                        $movedSince = $sinceFreeze[$line['article_id']] ?? 0;
                        $expectedAtCount = $line['expected_qty'] + $movedSince;
                        [$goods, $difference] = $open === 'nul' ? self::asZero($goods, $expectedAtCount) : [[], 0];
                        [$counted, $resolution] = $open === 'nul' ? [0, 'nul'] : [$expectedAtCount, 'ongewijzigd'];
                    }
                    $movementId = null;
                    if ($difference !== null && $difference !== 0) {
                        $article = $articles[$line['article_id']] ?? throw new CountConflict(CountText::get('changed'), 'item_missing');
                        // An archived article still gets its difference booked: the count is the truth.
                        $movementId = $this->ledger->bookFor([...$article, 'archived' => false], $difference, StockMovement::COUNT, 'telling:'.$current->number, $note, $actor,
                            $difference > 0 && $line['unit_cost_cents'] !== null ? $line['unit_cost_cents'] : false);
                        $booked++;
                        $bookedCents += $line['unit_cost_cents'] === null ? 0 : Quantity::valueCents($difference, $line['unit_cost_cents']);
                    }
                    StockCountLine::query()->whereKey($line['id'])->update([
                        'counted_qty' => Quantity::forDatabase($counted),
                        'resolution' => $resolution,
                        'expected_at_count' => $expectedAtCount === null ? null : Quantity::forDatabase($expectedAtCount),
                        'moved_since' => $movedSince === null ? null : Quantity::forDatabase($movedSince),
                        'off_shelf' => json_encode($goods, JSON_THROW_ON_ERROR),
                        'difference' => $difference === null ? null : Quantity::forDatabase($difference),
                        'movement_id' => $movementId,
                    ]);
                }
                $current->status = StockCount::CLOSED;
                $final = $this->compute($current, $current->lines()->get());
                $current->forceFill([
                    'status' => StockCount::CLOSED,
                    'closed_at' => CarbonImmutable::now(),
                    'closed_by' => $actor->id,
                    'closed_by_name' => mb_substr($actor->name, 0, 120),
                    'summary' => [
                        'totals' => [...$this->totals($final), 'booked' => $booked, 'booked_cents' => $bookedCents],
                        'stock_value_after' => $this->layers->totalValue(),
                        'closed_with' => ['open' => $open, 'accept_recounts' => $acceptRecounts],
                    ],
                ])->save();

                return $current;
            });
        } catch (StockException) {
            throw new CountConflict(CountText::get('changed'), 'item_missing');
        }
    }

    /**
     * What closing with "Tellen als 0" writes off now (Melding: TAK-0538): the uncounted lines with stock, their value
     * and the largest ones. Lines without a known price are counted apart, their value is not guessed.
     *
     * @param  list<Line>  $lines  computed lines of a running count
     * @param  bool  $byValue  largest by value, else by quantity (for who may not see purchase prices, also not their order)
     * @return array{lines: int, no_cost_lines: int, value_cents: int, largest: list<array{code: string, name: string, unit: string, quantity: int, value_cents: int|null}>}
     */
    public function writeOffAsZero(StockCount $count, array $lines, bool $byValue): array
    {
        $untouched = $count->status === StockCount::COUNTING ? array_values(array_filter($lines, static fn (array $line): bool => $line['counted_qty'] === null)) : [];
        $sinceFreeze = $this->movedSinceFreeze($count, $untouched);
        $found = [];
        foreach ($untouched as $line) {
            $quantity = -self::asZero($line['off_shelf'], $line['expected_qty'] + ($sinceFreeze[$line['article_id']] ?? 0))[1];
            if ($quantity > 0) {
                $cost = $line['unit_cost_cents'];
                $found[] = ['code' => $line['code'], 'name' => $line['name'], 'unit' => $line['unit'], 'quantity' => $quantity, 'value_cents' => $cost === null ? null : Quantity::valueCents($quantity, $cost)];
            }
        }
        usort($found, static fn (array $left, array $right): int => ($byValue ? ($right['value_cents'] ?? -1) <=> ($left['value_cents'] ?? -1) : 0)
            ?: $right['quantity'] <=> $left['quantity'] ?: strcmp($left['code'], $right['code']));
        $values = array_column($found, 'value_cents');

        return [
            'lines' => count($found),
            'no_cost_lines' => count(array_filter($values, is_null(...))),
            'value_cents' => (int) array_sum($values),
            'largest' => array_slice($found, 0, self::LARGEST),
        ];
    }

    /**
     * How much the stock of these lines moved since the count started.
     *
     * @param  list<Line>  $lines
     * @return array<string, int> article id => ten-thousandths
     */
    private function movedSinceFreeze(StockCount $count, array $lines): array
    {
        $moved = [];
        foreach ($this->ledger->movementsSince(array_map(static fn (array $line): string => $line['article_id'], $lines), $count->frozen_at) as $movement) {
            $moved[$movement['article_id']] = ($moved[$movement['article_id']] ?? 0) + $movement['quantity'];
        }

        return $moved;
    }

    /**
     * An uncounted line counted as 0: the goods off the shelf that stay in the books, and the difference to book.
     *
     * @param  list<Goods>  $goods
     * @return array{0: list<Goods>, 1: int}
     */
    private static function asZero(array $goods, int $expected): array
    {
        $applied = OffShelf::applied($goods, 0, $expected);

        return [$applied, OffShelf::total($applied) - $expected];
    }

    /**
     * Cancels a running count; nothing is booked, lines and inputs stay.
     *
     * @throws CountConflict
     */
    public function cancel(StockCount $count): StockCount
    {
        $changed = StockCount::query()->whereKey($count->id)->where('status', StockCount::COUNTING)->update(['status' => StockCount::CANCELLED, 'updated_at' => now()]);
        if ($changed === 0) {
            throw new CountConflict(CountText::get('not_running'), 'closed');
        }

        return $count->refresh();
    }

    /** Recount needed: the difference is at or above the amount, or at or above the percentage of the expected stock. */
    private function exceeds(StockCount $count, int $difference, int $differenceCents, int $expectedAtCount): bool
    {
        if ($difference === 0) {
            return false;
        }
        if ($count->threshold_cents > 0 && abs($differenceCents) >= $count->threshold_cents) {
            return true;
        }
        if ($count->threshold_pct > 0) {
            return $expectedAtCount === 0 || abs($difference) * 100 >= abs($expectedAtCount) * $count->threshold_pct;
        }

        return false;
    }

    /**
     * The next count number of a calendar year: VT2026-01. Highest number so far + 1, so a deleted count never gives
     * its number again (Melding: TAK-0190); the caller holds the start lock.
     */
    private function nextNumber(int $year): string
    {
        $prefix = 'VT'.$year.'-';
        $highest = 0;
        foreach (StockCount::query()->where('number', 'like', $prefix.'%')->pluck('number') as $number) {
            $sequence = is_string($number) ? substr($number, strlen($prefix)) : '';
            if (ctype_digit($sequence)) {
                $highest = max($highest, (int) $sequence);
            }
        }

        return $prefix.str_pad((string) ($highest + 1), 2, '0', STR_PAD_LEFT);
    }
}
