<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\Stock\Quantity;
use App\Domains\StockCounts\StockCount;
use App\Domains\StockCounts\StockCounts;

/**
 * The fields of a count the API returns. Quantities as decimal text, amounts in cents. The blind shape for counters
 * never holds an expected quantity, a difference or a price.
 *
 * @phpstan-import-type Line from StockCounts
 */
final class CountData
{
    /**
     * A count in a list or as the head of the detail page.
     *
     * @return array<string, mixed>
     */
    public static function count(StockCount $count): array
    {
        return [
            'id' => $count->id,
            'number' => $count->number,
            'kind' => $count->kind,
            'status' => $count->status,
            'reference_date' => $count->reference_date->toDateString(),
            'frozen_at' => $count->frozen_at->toIso8601String(),
            'locations' => $count->locations,
            'threshold_cents' => $count->threshold_cents,
            'threshold_pct' => $count->threshold_pct,
            'note' => $count->note,
            'created_by' => $count->created_by_name,
            'closed_at' => $count->closed_at?->toIso8601String(),
            'closed_by' => $count->closed_by_name,
        ];
    }

    /**
     * A line for the manager: expected, counted, difference and value.
     *
     * @param  Line  $line
     * @return array<string, mixed>
     */
    public static function line(array $line): array
    {
        return [
            'id' => $line['id'],
            'article_id' => $line['article_id'],
            'code' => $line['code'],
            'name' => $line['name'],
            'unit' => $line['unit'],
            'location' => $line['location'],
            'expected_qty' => Quantity::format($line['expected_qty']),
            'unit_cost_cents' => $line['unit_cost_cents'],
            'cost_source' => $line['cost_source'],
            'counted_qty' => self::quantity($line['counted_qty']),
            'counted_at' => $line['counted_at']?->toIso8601String(),
            'counted_by' => $line['counted_by'],
            'status' => $line['status'],
            'resolution' => $line['resolution'],
            'expected_at_count' => self::quantity($line['expected_at_count']),
            'moved_since' => self::quantity($line['moved_since']),
            'corrected' => $line['corrected'],
            'off_shelf_qty' => Quantity::format($line['off_shelf_qty']),
            'off_shelf' => array_map(static fn (array $goods): array => [...$goods, 'quantity' => Quantity::format($goods['quantity'])], $line['off_shelf']),
            'difference' => self::quantity($line['difference']),
            'difference_cents' => $line['difference_cents'],
            'value_before_cents' => $line['value_before_cents'],
            'value_counted_cents' => $line['value_counted_cents'],
            'recount_needed' => $line['recount_needed'],
        ];
    }

    /**
     * What "Tellen als 0" would write off.
     *
     * @param  array{lines: int, no_cost_lines: int, value_cents: int, largest: list<array{code: string, name: string, unit: string, quantity: int, value_cents: int|null}>}  $writeOff
     * @return array<string, mixed>
     */
    public static function writeOff(array $writeOff): array
    {
        return [...$writeOff, 'largest' => array_map(static fn (array $line): array => [...$line, 'quantity' => Quantity::format($line['quantity'])], $writeOff['largest'])];
    }

    /**
     * A line for blind counting: what to count and whether it is counted, nothing more.
     *
     * @param  Line  $line
     * @return array<string, mixed>
     */
    public static function blindLine(array $line): array
    {
        return [
            'id' => $line['id'],
            'code' => $line['code'],
            'name' => $line['name'],
            'unit' => $line['unit'],
            'ean' => $line['ean'],
            'location' => $line['location'],
            'status' => $line['status'],
            'counted_qty' => self::quantity($line['counted_qty']),
        ];
    }

    private static function quantity(?int $quantity): ?string
    {
        return $quantity === null ? null : Quantity::format($quantity);
    }
}
