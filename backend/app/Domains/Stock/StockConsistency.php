<?php

namespace App\Domains\Stock;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Webshop\Orders\OrderReferences;
use App\Domains\WorkOrders\WorkOrderReferences;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

/**
 * Whether the stock still adds up (Melding: TAK-0543): the level against the movements, the level against the open
 * layers, and reservations of work orders and orders that hold nothing any more. Read-only; Bewaking shows the outcome
 * and nothing is corrected automatically.
 *
 * Stock from before the movement log has no movement: it is what the first movement found (its balance minus its quantity).
 * An article without a movement or without a layer has nothing to compare with.
 */
final class StockConsistency
{
    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly ArticleDirectory $articles,
        private readonly WorkOrderReferences $workOrders,
        private readonly OrderReferences $orders,
    ) {}

    /**
     * The differences by article code; quantities in ten-thousandths.
     *
     * @return array{movements: list<array{code: string, on_hand: int, expected: int}>, layers: list<array{code: string, on_hand: int, expected: int}>, reservations: list<array{code: string, owner: string, quantity: int}>}
     */
    public function differences(): array
    {
        // One query per comparison sees one moment: a booking in between would look like a difference.
        $movements = $this->compare(<<<'SQL'
            select l.article_id, l.on_hand, first.opening + moved.total as expected
            from stock_levels l
            join (select article_id, sum(quantity) as total from stock_movements where tenant_id = :moved group by article_id) moved on moved.article_id = l.article_id
            join (select distinct on (article_id) article_id, balance - quantity as opening from stock_movements where tenant_id = :first order by article_id, created_at, id) first on first.article_id = l.article_id
            where l.tenant_id = :level and l.on_hand <> first.opening + moved.total
            SQL, ['moved', 'first', 'level']);
        $layers = $this->compare(<<<'SQL'
            select l.article_id, l.on_hand, open.total as expected
            from stock_levels l
            join (select article_id, sum(remaining) as total from stock_layers where tenant_id = :layer group by article_id) open on open.article_id = l.article_id
            where l.tenant_id = :level and greatest(0, l.on_hand) <> open.total
            SQL, ['layer', 'level']);

        return ['movements' => $movements, 'layers' => $layers, 'reservations' => $this->leftBehind()];
    }

    /**
     * @param  list<string>  $tenantNames  the names in the query that stand for the organisation
     * @return list<array{code: string, on_hand: int, expected: int}>
     */
    private function compare(string $sql, array $tenantNames): array
    {
        $rows = DB::select($sql, array_fill_keys($tenantNames, $this->tenancy->id()));
        /** @var list<object{article_id: string, on_hand: string, expected: string}> $rows */
        $found = $this->articles->byIds(array_column($rows, 'article_id'));
        $differences = array_map(static fn (object $row): array => [
            'code' => $found[$row->article_id]['code'] ?? $row->article_id, 'on_hand' => Quantity::parse($row->on_hand), 'expected' => Quantity::parse($row->expected),
        ], $rows);
        usort($differences, static fn (array $left, array $right): int => strcmp($left['code'], $right['code']));

        return $differences;
    }

    /**
     * Reservations of a work order or order that is closed.
     *
     * @return list<array{code: string, owner: string, quantity: int}>
     */
    private function leftBehind(): array
    {
        $closed = [];
        foreach ([[Reservations::WORK_ORDER, $this->workOrders], [Reservations::WEB_ORDER, $this->orders]] as [$column, $references]) {
            $ids = array_values(array_filter(StockReservation::query()->whereNotNull($column)->distinct()->pluck($column)->all(), is_string(...)));
            foreach ($references->byIds($ids) as $id => $owner) {
                if ($owner['closed']) {
                    $closed[$column][$id] = $owner['number'];
                }
            }
        }
        $reservations = [];
        foreach ($closed as $column => $numbers) {
            foreach (StockReservation::query()->select(['article_id', 'work_order_id', 'web_order_id', 'quantity'])->whereIn($column, array_keys($numbers))->get() as $reservation) {
                $reservations[] = ['article_id' => $reservation->article_id, 'owner' => $numbers[$reservation->work_order_id ?? (string) $reservation->web_order_id], 'quantity' => Quantity::parse($reservation->quantity)];
            }
        }
        $found = $this->articles->byIds(array_values(array_unique(array_column($reservations, 'article_id'))));
        $list = array_map(static fn (array $row): array => ['code' => $found[$row['article_id']]['code'] ?? $row['article_id'], 'owner' => $row['owner'], 'quantity' => $row['quantity']], $reservations);
        usort($list, static fn (array $left, array $right): int => strcmp($left['owner'].$left['code'], $right['owner'].$right['code']));

        return $list;
    }
}
