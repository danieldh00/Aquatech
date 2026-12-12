<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockReservation;

/**
 * The fields of a reservation the API returns: who holds it (werkorder or webshopbestelling) and how much.
 *
 * @phpstan-import-type ArticleBrief from ArticleDirectory
 */
final class ReservationData
{
    /**
     * @param  ArticleBrief|null  $article
     * @return array<string, mixed>
     */
    public static function of(StockReservation $reservation, ?array $article = null): array
    {
        return [
            'id' => $reservation->id,
            'article_id' => $reservation->article_id,
            'code' => $article['code'] ?? null,
            'name' => $article['name'] ?? null,
            'unit' => $article['unit'] ?? null,
            'owner' => $reservation->work_order_id !== null ? 'werkorder' : 'webshopbestelling',
            'owner_id' => $reservation->work_order_id ?? $reservation->web_order_id,
            'quantity' => Quantity::format(Quantity::parse($reservation->quantity)),
            'updated_at' => $reservation->updated_at?->toIso8601String(),
        ];
    }
}
