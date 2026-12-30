<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\MovementDocuments;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockMovement;

/**
 * The fields of stock the API returns. Quantities as decimal text, amounts in cents. Never a whole model.
 *
 * @phpstan-import-type ArticleBrief from ArticleDirectory
 * @phpstan-import-type Document from MovementDocuments
 */
final class StockData
{
    /**
     * One article with its stock.
     *
     * @param  ArticleBrief  $article
     * @param  array{value_cents: int, unknown: int}|null  $value
     * @return array<string, mixed>
     */
    public static function line(array $article, ?StockLevel $level, int $reserved, ?array $value): array
    {
        $onHand = $level === null ? 0 : Quantity::parse($level->on_hand);
        $minimum = $level === null ? 0 : Quantity::parse($level->min_qty);
        $available = $onHand - $reserved;

        return [
            'article_id' => $article['id'],
            'code' => $article['code'],
            'name' => $article['name'],
            'unit' => $article['unit'],
            'archived' => $article['archived'],
            'stock_managed' => $article['stock_managed'],
            'location' => $level->location ?? '',
            'on_hand' => Quantity::format($onHand),
            'reserved' => Quantity::format($reserved),
            'available' => Quantity::format($available),
            'min_qty' => Quantity::format($minimum),
            'reorder_qty' => $level?->reorder_qty === null ? null : Quantity::format(Quantity::parse($level->reorder_qty)),
            'below_minimum' => $minimum > 0 && ! $article['phase_out'] && $available < $minimum,
            'shortage' => $available < 0,
            'value_cents' => $value['value_cents'] ?? 0,
            'value_complete' => ($value['unknown'] ?? 0) === 0,
        ];
    }

    /**
     * One article with its stock and value at the end of an earlier day.
     *
     * @param  ArticleBrief  $article
     * @param  array{value_cents: int, unknown: int}|null  $value
     * @return array<string, mixed>
     */
    public static function then(array $article, int $onHand, ?array $value): array
    {
        return [
            'article_id' => $article['id'], 'code' => $article['code'], 'name' => $article['name'], 'unit' => $article['unit'], 'archived' => $article['archived'],
            'on_hand' => Quantity::format($onHand),
            'value_cents' => $value['value_cents'] ?? 0,
            'value_complete' => ($value['unknown'] ?? 0) === 0,
        ];
    }

    /**
     * One movement; with the article code and name when given.
     *
     * @param  ArticleBrief|null  $article
     * @param  Document|null  $document  what the source stands for, to link to
     * @return array<string, mixed>
     */
    public static function movement(StockMovement $movement, ?array $article = null, ?array $document = null): array
    {
        return [
            'id' => $movement->id,
            'article_id' => $movement->article_id,
            'code' => $article['code'] ?? null,
            'name' => $article['name'] ?? null,
            'unit' => $article['unit'] ?? null,
            'kind' => $movement->kind,
            'quantity' => Quantity::format(Quantity::parse($movement->quantity)),
            'balance' => Quantity::format(Quantity::parse($movement->balance)),
            'source' => $movement->shownSource(),
            'document' => $document,
            'note' => $movement->note,
            'user_name' => $movement->user_name,
            'created_at' => $movement->created_at->toIso8601String(),
        ];
    }
}
