<?php

namespace App\Domains\Stock;

use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reservations of stock (ADR 0030). A work order or web order holds per article what it still needs; available =
 * on hand − reserved. The owner domains (werkorders, webshop) call these methods; the link to their tables comes with
 * them. Replacing is idempotent: the given list becomes the reservation, quantities of 0 drop out.
 */
final class Reservations
{
    public const string WORK_ORDER = 'work_order_id';

    public const string WEB_ORDER = 'web_order_id';

    public function __construct(private readonly Tenancy $tenancy, private readonly PhaseOut $phaseOut) {}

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
            $this->phaseOut->later();
        });
    }

    /**
     * Adds to what owners reserve, in a fixed number of queries. A reservation that exists keeps its place in the line
     * (ComponentDemand).
     *
     * @param  self::WORK_ORDER|self::WEB_ORDER  $ownerColumn
     * @param  array<string, array<string, int>>  $quantities  owner id => article id => ten-thousandths, more than 0
     */
    public function add(string $ownerColumn, array $quantities): void
    {
        $existing = [];
        foreach ($quantities === [] ? [] : StockReservation::query()->whereIn($ownerColumn, array_keys($quantities))->get(['id', $ownerColumn, 'article_id', 'quantity']) as $reservation) {
            $existing[(string) $reservation->{$ownerColumn}][$reservation->article_id] = $reservation;
        }
        $rows = [];
        foreach ($quantities as $ownerId => $articles) {
            foreach ($articles as $articleId => $quantity) {
                $reservation = $existing[$ownerId][$articleId] ?? null;
                $rows[] = [
                    'id' => $reservation->id ?? (string) Str::uuid7(), 'tenant_id' => $this->tenancy->id(), $ownerColumn => $ownerId, 'article_id' => $articleId,
                    'quantity' => Quantity::forDatabase($quantity + ($reservation === null ? 0 : Quantity::parse($reservation->quantity))),
                ];
            }
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            StockReservation::query()->upsert($chunk, ['id'], ['quantity']);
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
        $this->phaseOut->later();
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
