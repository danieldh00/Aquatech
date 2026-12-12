<?php

namespace App\Domains\Stock;

use App\Domains\Articles\ArticleDirectory;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The only way stock changes (ADR 0030): every booking locks the stock row of the article, writes the movement with
 * the balance after it and processes the FIFO layers, all inside the caller's transaction (or its own). Other domains
 * (Inkoop, later werkorders and webshop) book through receive() and book(); they never write the stock tables.
 *
 * @phpstan-import-type ArticleBrief from ArticleDirectory
 */
final class StockLedger
{
    public function __construct(
        private readonly ArticleDirectory $articles,
        private readonly CostLayers $layers,
    ) {}

    /**
     * Books a change of stock for one article. Refuses an unknown or archived article and an article group.
     *
     * @param  int  $delta  change in ten-thousandths (positive = in, negative = out)
     * @param  int|null|false  $unitCostCents  purchase price per unit of an increase; false = not given (current price)
     * @return string the id of the movement
     *
     * @throws StockException
     */
    public function book(string $articleId, int $delta, string $kind, string $source, string $note, ?User $actor, int|null|false $unitCostCents = false, ?string $workOrderId = null): string
    {
        $article = $this->articles->find($articleId);
        if ($article === null) {
            throw new StockException(StockText::get('not_found'));
        }

        return DB::transaction(fn (): string => $this->bookFor($article, $delta, $kind, $source, $note, $actor, $unitCostCents, $workOrderId));
    }

    /**
     * Receipt of goods, for the domain Inkoop: one receipt movement per line with a FIFO layer at the given price
     * (null = unknown, never guessed). Runs inside the caller's transaction; throws when a line is refused.
     *
     * @param  list<array{article_id: string, quantity: string, unit_cost_cents: int|null}>  $lines
     *
     * @throws StockException
     */
    public function receive(array $lines, string $source, ?string $actorId): void
    {
        $actor = $actorId === null ? null : User::query()->find($actorId);
        $articles = $this->articles->byIds(array_values(array_map(static fn (array $line): string => $line['article_id'], $lines)));
        DB::transaction(function () use ($lines, $source, $actor, $articles): void {
            foreach ($lines as $line) {
                $article = $articles[$line['article_id']] ?? null;
                if ($article === null) {
                    throw new StockException(StockText::get('not_found'));
                }
                $quantity = Quantity::parse($line['quantity']);
                if ($quantity <= 0) {
                    throw new StockException(StockText::get('receipt_positive'));
                }
                $this->bookFor($article, $quantity, StockMovement::RECEIPT, $source, '', $actor, $line['unit_cost_cents']);
            }
        });
    }

    /**
     * Stock per article as decimal text: on hand, reserved, minimum and "order up to". null = every stock-managed,
     * active article that has a stock row; article groups never.
     *
     * @param  list<string>|null  $articleIds
     * @return array<string, array{on_hand: string, reserved: string, min_qty: string, reorder_qty: string|null}>
     */
    public function levels(?array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $query = StockLevel::query()->select(['article_id', 'on_hand', 'min_qty', 'reorder_qty']);
        if ($articleIds !== null) {
            $query->whereIn('article_id', $articleIds);
        }
        $rows = $query->get();
        $articles = $this->articles->byIds(array_values(array_map(static fn (StockLevel $level): string => $level->article_id, $rows->all())));
        $reserved = $this->reserved(array_keys($articles));
        $levels = [];
        foreach ($rows as $level) {
            $article = $articles[$level->article_id] ?? null;
            if ($article === null || $article['is_group'] || ($articleIds === null && ($article['archived'] || ! $article['stock_managed']))) {
                continue;
            }
            $levels[$level->article_id] = [
                'on_hand' => Quantity::format(Quantity::parse($level->on_hand)),
                'reserved' => Quantity::format($reserved[$level->article_id] ?? 0),
                'min_qty' => Quantity::format(Quantity::parse($level->min_qty)),
                'reorder_qty' => $level->reorder_qty === null ? null : Quantity::format(Quantity::parse($level->reorder_qty)),
            ];
        }

        return $levels;
    }

    /**
     * The reserved quantity per article in ten-thousandths.
     *
     * @param  list<string>  $articleIds
     * @return array<string, int>
     */
    public function reserved(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $reserved = [];
        $rows = StockReservation::query()->whereIn('article_id', $articleIds)->groupBy('article_id')
            ->select('article_id')->selectRaw('sum(quantity) as quantity')->toBase()->get();
        foreach ($rows as $row) {
            /** @var object{article_id: string, quantity: string|int|float} $row */
            $reserved[$row->article_id] = Quantity::parse((string) $row->quantity);
        }

        return $reserved;
    }

    /**
     * Books for an article already looked up. Locks the stock row first, so two bookings never read the same balance.
     *
     * @param  ArticleBrief  $article
     *
     * @throws StockException
     */
    public function bookFor(array $article, int $delta, string $kind, string $source, string $note, ?User $actor, int|null|false $unitCostCents = false, ?string $workOrderId = null): string
    {
        if ($article['archived']) {
            throw new StockException(StockText::get('archived'));
        }
        if ($article['is_group']) {
            throw new StockException(StockText::get('group'));
        }
        $level = $this->lockedLevel($article['id']);
        $before = Quantity::parse($level->on_hand);
        $after = $before + $delta;
        $at = CarbonImmutable::now();
        StockLevel::query()->whereKey($level->id)->update(['on_hand' => Quantity::forDatabase($after), 'updated_at' => $at]);
        $movement = StockMovement::query()->create([
            'article_id' => $article['id'],
            'kind' => $kind,
            'quantity' => Quantity::forDatabase($delta),
            'balance' => Quantity::forDatabase($after),
            'source' => mb_substr($source, 0, 80),
            'note' => mb_substr($note, 0, 300),
            'work_order_id' => $workOrderId,
            'user_id' => $actor?->id,
            'user_name' => mb_substr($actor->name ?? '', 0, 120),
            'created_at' => $at,
        ]);
        $this->layers->record($article['id'], $article['cost_price_cents'], $movement->id, $kind, $delta, $before, $unitCostCents, $at);

        return $movement->id;
    }

    /**
     * The stock row of an article, created when missing, locked for this transaction.
     */
    public function lockedLevel(string $articleId): StockLevel
    {
        StockLevel::query()->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'tenant_id' => app(Tenancy::class)->id(),
            'article_id' => $articleId,
            'created_at' => CarbonImmutable::now(),
            'updated_at' => CarbonImmutable::now(),
        ]);

        return StockLevel::query()->where('article_id', $articleId)->lockForUpdate()->firstOrFail();
    }

    /**
     * Movements of the given articles after a moment, oldest first (for a count: what changed since freezing).
     *
     * @param  list<string>  $articleIds
     * @return list<array{article_id: string, quantity: int, created_at: CarbonImmutable}>
     */
    public function movementsSince(array $articleIds, CarbonImmutable $since): array
    {
        if ($articleIds === []) {
            return [];
        }
        $movements = [];
        foreach (StockMovement::query()->select(['article_id', 'quantity', 'created_at'])->whereIn('article_id', $articleIds)
            ->where('created_at', '>', $since)->orderBy('created_at')->get() as $movement) {
            $movements[] = ['article_id' => $movement->article_id, 'quantity' => Quantity::parse($movement->quantity), 'created_at' => $movement->created_at];
        }

        return $movements;
    }

    /**
     * Locks the stock rows of the given articles for this transaction, in a fixed order (no deadlock), creating missing
     * rows. A booking that commits now is visible afterwards; a new one waits until the transaction ends.
     *
     * @param  list<string>  $articleIds
     */
    public function lockArticles(array $articleIds): void
    {
        $ids = array_values(array_unique($articleIds));
        sort($ids);
        foreach (array_chunk($ids, 500) as $chunk) {
            $now = CarbonImmutable::now();
            StockLevel::query()->insertOrIgnore(array_map(static fn (string $id): array => [
                'id' => (string) Str::uuid7(), 'tenant_id' => app(Tenancy::class)->id(), 'article_id' => $id, 'created_at' => $now, 'updated_at' => $now,
            ], $chunk));
            StockLevel::query()->select('id')->whereIn('article_id', $chunk)->orderBy('article_id')->lockForUpdate()->get();
        }
    }

    /**
     * On hand (ten-thousandths) and location per article; articles without a stock row are left out (zero, no location).
     *
     * @param  list<string>  $articleIds
     * @return array<string, array{on_hand: int, location: string}>
     */
    public function snapshot(array $articleIds): array
    {
        $snapshot = [];
        foreach (array_chunk(array_values(array_unique($articleIds)), 1000) as $chunk) {
            foreach (StockLevel::query()->select(['article_id', 'on_hand', 'location'])->whereIn('article_id', $chunk)->get() as $level) {
                $snapshot[$level->article_id] = ['on_hand' => Quantity::parse($level->on_hand), 'location' => $level->location];
            }
        }

        return $snapshot;
    }
}
