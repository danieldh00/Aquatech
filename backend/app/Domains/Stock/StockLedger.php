<?php

namespace App\Domains\Stock;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Articles\Composition\Compositions;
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
    private const string MANUAL_SOURCE = 'handmatig';

    public function __construct(
        private readonly ArticleDirectory $articles,
        private readonly CostLayers $layers,
        private readonly Compositions $compositions,
        private readonly ComponentDemand $demand,
        private readonly PhaseOut $phaseOut,
    ) {}

    /**
     * Books a change of stock for one article. Refuses an unknown or archived article (not one that was archived because it was
     * sold out) and an article group.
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
        $articles = $this->articles->byIds(array_map(static fn (array $line): string => $line['article_id'], $lines));
        DB::transaction(function () use ($lines, $source, $actor, $articles): void {
            $this->lockArticles(array_keys($articles));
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
     * The reserved quantity per article in ten-thousandths: its own reservations and what composed products that still
     * have to be made hold of it (ADR 0174).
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

        foreach ($this->demand->held($articleIds) as $articleId => $quantity) {
            $reserved[$articleId] = ($reserved[$articleId] ?? 0) + $quantity;
        }

        return $reserved;
    }

    /**
     * Books for an article already looked up. Locks the stock row first, so two bookings never read the same balance.
     * An issue (sale, work order) of a composed product beyond its assembled stock makes the missing pieces first, so
     * the parts leave the stock exactly once; a count or correction never touches the parts (ADR 0174).
     *
     * @param  ArticleBrief  $article
     *
     * @throws StockException
     */
    public function bookFor(array $article, int $delta, string $kind, string $source, string $note, ?User $actor, int|null|false $unitCostCents = false, ?string $workOrderId = null): string
    {
        if (! $article['bookable']) {
            throw new StockException(StockText::get('archived'));
        }
        if ($article['is_group']) {
            throw new StockException(StockText::get('group'));
        }
        $level = $this->lockedLevel($article['id']);
        $before = Quantity::parse($level->on_hand);
        if ($kind === StockMovement::ISSUE && -$delta > max(0, $before) && $this->make($article, -$delta - max(0, $before), $source, $note, $actor)) {
            $before = Quantity::parse($this->lockedLevel($article['id'])->on_hand);
        }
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
        $this->phaseOut->later();

        return $movement->id;
    }

    /**
     * Makes pieces of a composed product from its parts (positive) or takes them apart again (negative), for "Mutatie
     * boeken" (Melding: TAK-0373). Refuses when a part, or for taking apart the product itself, has too little on hand.
     *
     * @param  ArticleBrief  $article
     * @param  int  $quantity  in ten-thousandths, not zero
     * @param  string|null  $clientId  key of one filled-in form: the same key again books nothing (false)
     *
     * @throws StockException
     */
    public function assemble(array $article, int $quantity, string $note, ?User $actor, ?string $clientId = null): bool
    {
        return DB::transaction(function () use ($article, $quantity, $note, $actor, $clientId): bool {
            $this->lockArticles([$article['id']]);
            if ($this->bookedBefore($article['id'], $clientId) !== null) {
                return false;
            }
            $source = self::manualSource($clientId);
            $parts = $this->compositions->stockPartsOf([$article['id']])[$article['id']] ?? [];
            if ($parts === []) {
                throw new StockException(StockText::get('assemble_not_composed'));
            }
            $needed = $quantity > 0 ? array_map(static fn (array $part): array => ['article_id' => $part['article_id'], 'quantity' => self::times($quantity, $part['quantity'])], $parts)
                : [['article_id' => $article['id'], 'quantity' => -$quantity]];
            $stock = $this->snapshot(array_column($needed, 'article_id'));
            foreach ($needed as $need) {
                $onHand = $stock[$need['article_id']]['on_hand'] ?? 0;
                if ($need['quantity'] > $onHand) {
                    throw new StockException(StockText::get('assemble_short', [
                        'code' => $this->articles->codeOf($need['article_id']) ?? '', 'needed' => self::dutch($need['quantity']), 'stock' => self::dutch($onHand),
                    ]));
                }
            }
            $quantity > 0 ? $this->make($article, $quantity, $source, $note, $actor) : $this->takeApart($article, -$quantity, $parts, $source, $note, $actor);

            return true;
        });
    }

    /**
     * Books the parts off (FIFO) and the made pieces in, at the value of the layers the parts came from; an unknown price
     * of a part makes the price of the pieces unknown, never a guess. False when the article is not composed.
     *
     * @param  ArticleBrief  $article
     *
     * @throws StockException
     */
    private function make(array $article, int $quantity, string $source, string $note, ?User $actor): bool
    {
        $parts = $this->compositions->stockPartsOf([$article['id']])[$article['id']] ?? [];
        if ($parts === []) {
            return false;
        }
        $value = 0;
        $text = self::assemblyNote(self::dutch($quantity).' × '.$article['code'].' samengesteld', $note);
        foreach ($this->briefsOf($parts) as [$part, $perPiece]) {
            $taken = $this->layers->valueTaken($this->bookFor($part, -self::times($quantity, $perPiece), StockMovement::ASSEMBLY, $source, $text, $actor));
            $value = $value === null || $taken === null ? null : $value + $taken;
        }
        $this->bookFor($article, $quantity, StockMovement::ASSEMBLY, $source, $text, $actor, $value === null ? null : (int) round($value * Quantity::SCALE / $quantity));

        return true;
    }

    /**
     * Books the pieces off and the parts back in. The value of the pieces is spread over the parts by their current cost
     * price; without a known value the parts come back at their current cost price.
     *
     * @param  ArticleBrief  $article
     * @param  list<array{article_id: string, quantity: int}>  $parts
     *
     * @throws StockException
     */
    private function takeApart(array $article, int $quantity, array $parts, string $source, string $note, ?User $actor): void
    {
        $text = self::assemblyNote(self::dutch($quantity).' × '.$article['code'].' uit elkaar gehaald', $note);
        $value = $this->layers->valueTaken($this->bookFor($article, -$quantity, StockMovement::ASSEMBLY, $source, $text, $actor));
        $briefs = $this->briefsOf($parts);
        $current = 0;
        foreach ($briefs as [$part, $perPiece]) {
            $current += self::times($quantity, $perPiece) * ($part['cost_price_cents'] ?? 0) / Quantity::SCALE;
        }
        foreach ($briefs as [$part, $perPiece]) {
            $unit = $value === null || $current <= 0 || $part['cost_price_cents'] === null ? false : (int) round($part['cost_price_cents'] * $value / $current);
            $this->bookFor($part, self::times($quantity, $perPiece), StockMovement::ASSEMBLY, $source, $text, $actor, $unit);
        }
    }

    /**
     * The parts looked up, in the order of the composition. Whoever books more than one line calls lockArticles() first.
     *
     * @param  list<array{article_id: string, quantity: int}>  $parts
     * @return list<array{0: ArticleBrief, 1: int}>
     *
     * @throws StockException
     */
    private function briefsOf(array $parts): array
    {
        $articles = $this->articles->byIds(array_column($parts, 'article_id'));
        $found = [];
        foreach ($parts as $part) {
            $article = $articles[$part['article_id']] ?? throw new StockException(StockText::get('not_found'));
            if (! $article['bookable']) {
                throw new StockException(StockText::get('assemble_archived', ['code' => $article['code']]));
            }
            $found[] = [$article, $part['quantity']];
        }

        return $found;
    }

    /** A number of pieces times the quantity per piece, both in ten-thousandths. */
    private static function times(int $pieces, int $perPiece): int
    {
        return (int) round($pieces * $perPiece / Quantity::SCALE);
    }

    private static function dutch(int $quantity): string
    {
        return str_replace('.', ',', Quantity::format($quantity));
    }

    private static function assemblyNote(string $what, string $note): string
    {
        return $note === '' ? $what : $what.' — '.$note;
    }

    /** Source of a booking by hand: `handmatig`, with the key of the form that was filled in behind it. */
    public static function manualSource(?string $clientId): string
    {
        return $clientId === null ? self::MANUAL_SOURCE : self::MANUAL_SOURCE.':'.$clientId;
    }

    /**
     * The movement that was already booked by hand for this article under the key (a lost answer, sent again), or null.
     * Call it while the stock row is locked: that lock also serialises two requests with the same key.
     */
    public function bookedBefore(string $articleId, ?string $clientId): ?string
    {
        $id = $clientId === null ? null : StockMovement::query()->where('article_id', $articleId)->where('source', self::manualSource($clientId))->value('id');

        return is_string($id) ? $id : null;
    }

    /**
     * The given articles whose stock is not kept ("Voorraad bijhouden" off): always deliverable, never booked or reserved.
     * A composed product with parts in stock is not one of them: its parts limit it and leave the stock with it.
     *
     * @param  list<string>  $articleIds
     * @return list<string>
     */
    public function untracked(array $articleIds): array
    {
        $loose = array_filter($this->articles->byIds($articleIds), static fn (array $article): bool => ! $article['stock_managed']);

        return array_keys(array_diff_key($loose, $this->compositions->stockPartsOf(array_keys($loose))));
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
     * @return list<array{article_id: string, quantity: int, kind: string, source: string, created_at: CarbonImmutable}>
     */
    public function movementsSince(array $articleIds, CarbonImmutable $since): array
    {
        if ($articleIds === []) {
            return [];
        }
        $movements = [];
        foreach (StockMovement::query()->select(['article_id', 'quantity', 'kind', 'source', 'created_at'])->whereIn('article_id', $articleIds)
            ->where('created_at', '>', $since)->orderBy('created_at')->get() as $movement) {
            $movements[] = ['article_id' => $movement->article_id, 'quantity' => Quantity::parse($movement->quantity), 'kind' => $movement->kind, 'source' => $movement->source, 'created_at' => $movement->created_at];
        }

        return $movements;
    }

    /**
     * Locks the stock rows of the given articles for this transaction, in a fixed order (no deadlock), creating missing
     * rows. A booking that commits now is visible afterwards; a new one waits until the transaction ends. The parts of a
     * composed product are locked with it: making pieces books them too.
     *
     * @param  list<string>  $articleIds
     */
    public function lockArticles(array $articleIds): void
    {
        $parts = $this->compositions->stockPartsOf($articleIds);
        $ids = array_values(array_unique([...$articleIds, ...array_column(array_merge(...array_values($parts)), 'article_id')]));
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
