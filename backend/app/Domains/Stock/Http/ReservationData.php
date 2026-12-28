<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\ReservationOwners;
use App\Domains\Stock\StockReservation;
use Carbon\CarbonImmutable;

/**
 * The fields of a reservation the API returns: who holds it (werkorder or webshopbestelling) and how much. `part_of` is
 * the code of the composed product that still has to be made for it (Melding: TAK-0373), else null.
 *
 * @phpstan-import-type ArticleBrief from ArticleDirectory
 * @phpstan-import-type Owner from ReservationOwners
 */
final class ReservationData
{
    /**
     * @param  ArticleBrief|null  $article
     * @param  Owner|null  $owner
     * @return array<string, mixed>
     */
    public static function of(StockReservation $reservation, ?array $article = null, ?array $owner = null): array
    {
        return [
            'id' => $reservation->id,
            'article_id' => $reservation->article_id,
            'code' => $article['code'] ?? null,
            'name' => $article['name'] ?? null,
            'unit' => $article['unit'] ?? null,
            'owner' => $reservation->work_order_id !== null ? 'werkorder' : 'webshopbestelling',
            'owner_id' => $reservation->work_order_id ?? $reservation->web_order_id,
            'owner_number' => $owner['number'] ?? null,
            'customer' => $owner['customer'] ?? null,
            'quantity' => Quantity::format(Quantity::parse($reservation->quantity)),
            'part_of' => null,
            'updated_at' => $reservation->updated_at?->toIso8601String(),
        ];
    }

    /**
     * What a composed product that still has to be made holds of one of its parts.
     *
     * @param  array{article_id: string, composed_id: string, work_order_id: string|null, web_order_id: string|null, quantity: int, updated_at: CarbonImmutable|null}  $held
     * @param  ArticleBrief|null  $article
     * @param  Owner|null  $owner
     * @return array<string, mixed>
     */
    public static function ofPart(array $held, string $composedCode, ?array $article = null, ?array $owner = null): array
    {
        $ownerId = $held['work_order_id'] ?? $held['web_order_id'];

        return [
            'id' => $ownerId.':'.$held['composed_id'].':'.$held['article_id'],
            'article_id' => $held['article_id'],
            'code' => $article['code'] ?? null,
            'name' => $article['name'] ?? null,
            'unit' => $article['unit'] ?? null,
            'owner' => $held['work_order_id'] !== null ? 'werkorder' : 'webshopbestelling',
            'owner_id' => $ownerId,
            'owner_number' => $owner['number'] ?? null,
            'customer' => $owner['customer'] ?? null,
            'quantity' => Quantity::format($held['quantity']),
            'part_of' => $composedCode,
            'updated_at' => $held['updated_at']?->toIso8601String(),
        ];
    }
}
