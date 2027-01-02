<?php

namespace App\Domains\Stock\Booking;

use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockMovement;
use Carbon\CarbonImmutable;

/**
 * The receipts that are booked already for a list of articles (Melding: TAK-0679), to find the one a line of the file of
 * "Voorraad boeken" belongs to: the same quantity, and the same purchase price where that tells them apart. When an article
 * was received twice like that, the booking that holds most lines of the file decides: a file was booked as a whole.
 *
 * @phpstan-type Receipt array{id: string, quantity: int, remaining: int, unit_cost_cents: int|null, freight_cents: int|null, freight_source: string, received_at: CarbonImmutable, date: string, batch: string}
 */
final class BookedReceipts
{
    /** How long ago a receipt of the same quantity and price still points at reading a file twice. */
    private const int RECENT_DAYS = 30;

    /** @var array<string, int> the number of lines of the file per booking */
    private array $votes = [];

    /**
     * @param  array<string, list<Receipt>>  $receipts  by article id, newest first
     */
    private function __construct(private readonly array $receipts) {}

    /**
     * @param  list<string>  $articleIds
     */
    public static function of(array $articleIds): self
    {
        $receipts = [];
        foreach (array_chunk($articleIds, 1000) as $chunk) {
            $layers = StockLayer::query()->select(['id', 'article_id', 'movement_id', 'quantity', 'remaining', 'unit_cost_cents', 'freight_cents', 'freight_source', 'received_at'])
                ->where('source', StockMovement::RECEIPT)->whereIn('article_id', $chunk)->orderByDesc('received_at')->orderByDesc('id')->get();
            $sources = [];
            foreach (array_chunk(array_values(array_filter($layers->pluck('movement_id')->all(), is_string(...))), 1000) as $movementIds) {
                $sources += StockMovement::query()->whereIn('id', $movementIds)->pluck('source', 'id')->all();
            }
            foreach ($layers as $layer) {
                $source = $sources[$layer->movement_id ?? ''] ?? '';
                $receipts[$layer->article_id][] = [
                    'id' => $layer->id, 'quantity' => Quantity::parse($layer->quantity), 'remaining' => Quantity::parse($layer->remaining),
                    'unit_cost_cents' => $layer->unit_cost_cents, 'freight_cents' => $layer->freight_cents, 'freight_source' => $layer->freight_source,
                    'received_at' => $layer->received_at, 'date' => $layer->received_at->setTimezone('Europe/Amsterdam')->format('d-m-Y'),
                    'batch' => is_string($source) ? $source : '',
                ];
            }
        }

        return new self($receipts);
    }

    /**
     * Counts per booking how many lines of the file it can be.
     *
     * @param  list<array{article_id: string, quantity: int|null, unit_cost_cents: int|null}>  $rows
     */
    public function choose(array $rows): void
    {
        foreach ($rows as $row) {
            foreach (array_unique(array_column($row['quantity'] === null ? [] : $this->same($row['article_id'], $row['quantity'], $row['unit_cost_cents']), 'batch')) as $batch) {
                $this->votes[$batch] = ($this->votes[$batch] ?? 0) + 1;
            }
        }
    }

    /**
     * The receipts a line can belong to; exactly one when it is clear.
     *
     * @param  int|null  $quantity  null = not filled in: every receipt of the article
     * @return list<Receipt>
     */
    public function matching(string $articleId, ?int $quantity, ?int $unitCostCents): array
    {
        if ($quantity === null) {
            return $this->receipts[$articleId] ?? [];
        }
        $same = $this->same($articleId, $quantity, $unitCostCents);
        $most = max([0, ...array_map(fn (array $receipt): int => $this->votes[$receipt['batch']] ?? 0, $same)]);

        return array_values(array_filter($same, fn (array $receipt): bool => ($this->votes[$receipt['batch']] ?? 0) === $most));
    }

    /** The date of a recent receipt through this page with the same quantity and price, or null. */
    public function recent(string $articleId, int $quantity, ?int $unitCostCents): ?string
    {
        $since = CarbonImmutable::now()->subDays(self::RECENT_DAYS);
        foreach ($this->receipts[$articleId] ?? [] as $receipt) {
            if ($receipt['quantity'] === $quantity && $receipt['unit_cost_cents'] === $unitCostCents && $receipt['received_at'] >= $since && str_starts_with($receipt['batch'], 'bulk-boeken')) {
                return $receipt['date'];
            }
        }

        return null;
    }

    /**
     * @return list<Receipt>
     */
    private function same(string $articleId, int $quantity, ?int $unitCostCents): array
    {
        $same = array_values(array_filter($this->receipts[$articleId] ?? [], static fn (array $receipt): bool => $receipt['quantity'] === $quantity));
        $priced = array_values(array_filter($same, static fn (array $receipt): bool => $receipt['unit_cost_cents'] === $unitCostCents));

        return $priced === [] ? $same : $priced;
    }
}
