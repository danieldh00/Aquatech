<?php

namespace App\Domains\Stock;

/**
 * Minimum and maximum ("aanvullen tot") stock of many articles, for the article Excel file (Melding: TAK-0674). Quantities are in
 * ten-thousandths (Quantity). The stock itself never changes here.
 */
final class StockSettings
{
    public function __construct(private readonly StockLedger $ledger) {}

    /**
     * @param  list<string>  $articleIds
     * @return array<string, array{min: int, max: int|null}> an article without a stock row is left out
     */
    public function of(array $articleIds): array
    {
        $settings = [];
        foreach (array_chunk($articleIds, 1000) as $chunk) {
            foreach (StockLevel::query()->whereIn('article_id', $chunk)->get(['article_id', 'min_qty', 'reorder_qty']) as $level) {
                $settings[$level->article_id] = ['min' => Quantity::parse($level->min_qty), 'max' => Quantity::fromDatabase($level->reorder_qty)];
            }
        }

        return $settings;
    }

    /** Null leaves a value as it is. Call inside the caller's transaction. */
    public function save(string $articleId, ?int $min, ?int $max): void
    {
        $update = [];
        if ($min !== null) {
            $update['min_qty'] = Quantity::forDatabase($min);
        }
        if ($max !== null) {
            $update['reorder_qty'] = Quantity::forDatabase($max);
        }
        if ($update !== []) {
            StockLevel::query()->whereKey($this->ledger->lockedLevel($articleId)->id)->update([...$update, 'updated_at' => now()]);
        }
    }
}
