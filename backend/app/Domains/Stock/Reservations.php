<?php

namespace App\Domains\Stock;

use Illuminate\Support\Facades\DB;

/**
 * Reservations of stock (ADR 0030). A work order or web order holds per article what it still needs; available =
 * on hand − reserved. The owner domains (werkorders, webshop) call these methods; the link to their tables comes with
 * them. Replacing is idempotent: the given list becomes the reservation, quantities of 0 drop out.
 */
final class Reservations
{
    public const string WORK_ORDER = 'work_order_id';

    public const string WEB_ORDER = 'web_order_id';

    /**
     * Replaces what an owner reserves.
     *
     * @param  self::WORK_ORDER|self::WEB_ORDER  $ownerColumn
     * @param  array<string, int>  $quantities  article id => ten-thousandths
     */
    public function replace(string $ownerColumn, string $ownerId, array $quantities): void
    {
        DB::transaction(function () use ($ownerColumn, $ownerId, $quantities): void {
            StockReservation::query()->where($ownerColumn, $ownerId)->delete();
            foreach ($quantities as $articleId => $quantity) {
                if ($quantity <= 0) {
                    continue;
                }
                StockReservation::query()->create(['article_id' => $articleId, $ownerColumn => $ownerId, 'quantity' => Quantity::forDatabase($quantity)]);
            }
        });
    }

    /**
     * Adds to what an owner reserves. A reservation that exists keeps its place in the line (ComponentDemand).
     *
     * @param  self::WORK_ORDER|self::WEB_ORDER  $ownerColumn
     * @param  array<string, int>  $quantities  article id => ten-thousandths
     */
    public function add(string $ownerColumn, string $ownerId, array $quantities): void
    {
        foreach (array_filter($quantities, static fn (int $quantity): bool => $quantity > 0) as $articleId => $quantity) {
            $reservation = StockReservation::query()->firstOrNew(['article_id' => $articleId, $ownerColumn => $ownerId]);
            $reservation->quantity = Quantity::forDatabase($quantity + ($reservation->exists ? Quantity::parse($reservation->quantity) : 0));
            $reservation->save();
        }
    }

    /**
     * Releases everything an owner reserves.
     *
     * @param  self::WORK_ORDER|self::WEB_ORDER  $ownerColumn
     */
    public function release(string $ownerColumn, string $ownerId): void
    {
        StockReservation::query()->where($ownerColumn, $ownerId)->delete();
    }

    /**
     * What one owner reserves per article, in ten-thousandths.
     *
     * @param  self::WORK_ORDER|self::WEB_ORDER  $ownerColumn
     * @param  list<string>  $articleIds
     * @return array<string, int>
     */
    public function totalsFor(string $ownerColumn, string $ownerId, array $articleIds = []): array
    {
        $query = StockReservation::query()->where($ownerColumn, $ownerId);
        if ($articleIds !== []) {
            $query->whereIn('article_id', $articleIds);
        }
        $totals = [];
        foreach ($query->get(['article_id', 'quantity']) as $reservation) {
            $totals[$reservation->article_id] = ($totals[$reservation->article_id] ?? 0) + Quantity::parse($reservation->quantity);
        }

        return $totals;
    }

    /**
     * What several owners reserve, per owner and article, in ten-thousandths.
     *
     * @param  self::WORK_ORDER|self::WEB_ORDER  $ownerColumn
     * @param  list<string>  $ownerIds
     * @return array<string, array<string, int>>
     */
    public function perOwner(string $ownerColumn, array $ownerIds): array
    {
        $totals = [];
        foreach (array_chunk($ownerIds, 1000) as $chunk) {
            foreach (StockReservation::query()->whereIn($ownerColumn, $chunk)->get([$ownerColumn, 'article_id', 'quantity']) as $reservation) {
                $ownerId = (string) $reservation->{$ownerColumn};
                $totals[$ownerId][$reservation->article_id] = ($totals[$ownerId][$reservation->article_id] ?? 0) + Quantity::parse($reservation->quantity);
            }
        }

        return $totals;
    }
}
