<?php

namespace App\Support\Legacy;

use Illuminate\Support\Facades\DB;

/**
 * Links between imported rows of the old app whose parent may arrive in a later import step (Melding: TAK-0199).
 * The links have foreign keys, so an importer that runs before the parent writes an empty link (`keep`), and the
 * importer of the parent fills it afterwards from the old app (`restore`). Rows keep their id from the old app, so the
 * link is found back by id. Restoring never overwrites a link that is set.
 */
final class LegacyLinks
{
    /**
     * Link columns filled from the same column of the same table in the old app.
     *
     * @var list<array{table: string, column: string, parent: string}>
     */
    private const array SAME_COLUMN = [
        ['table' => 'stock_movements', 'column' => 'work_order_id', 'parent' => 'work_orders'],
        ['table' => 'invoices', 'column' => 'work_order_id', 'parent' => 'work_orders'],
        ['table' => 'invoices', 'column' => 'quote_id', 'parent' => 'quotes'],
        ['table' => 'purchase_orders', 'column' => 'web_order_id', 'parent' => 'web_orders'],
        ['table' => 'work_orders', 'column' => 'quote_id', 'parent' => 'quotes'],
        ['table' => 'work_orders', 'column' => 'plan_id', 'parent' => 'plans'],
        ['table' => 'quotes', 'column' => 'plan_id', 'parent' => 'plans'],
    ];

    /**
     * The ids of the rows of a table in this organisation, as a set.
     *
     * @return array<string, true>
     */
    public static function existing(string $table, string $tenantId): array
    {
        $ids = [];
        foreach (DB::table($table)->where('tenant_id', $tenantId)->pluck('id') as $id) {
            $ids[LegacyValue::id($id)] = true;
        }

        return $ids;
    }

    /**
     * The link when its parent row is here, otherwise null (restored later by the parent's importer).
     *
     * @param  array<string, true>  $existing  ids of the parent table (see existing())
     */
    public static function keep(string $id, array $existing): ?string
    {
        return $id !== '' && isset($existing[$id]) ? $id : null;
    }

    /**
     * Fills empty links whose parent row is here now, from the old app. Safe to run any number of times.
     *
     * @return int the number of links filled
     */
    public static function restore(LegacySchema $legacy, string $legacyTenantId, string $tenantId): int
    {
        $filled = 0;
        foreach (self::SAME_COLUMN as $link) {
            if (! $legacy->hasColumn($link['table'], $link['column'])) {
                continue;
            }
            $pairs = [];
            foreach ($legacy->table($link['table'])->where('tenant_id', $legacyTenantId)->whereNotNull($link['column'])->get(['id', $link['column']]) as $old) {
                $pairs[LegacyValue::id($old->id)] = LegacyValue::id($old->{$link['column']});
            }
            $filled += self::fill($link['table'], $link['column'], $link['parent'], $pairs, $tenantId);
        }
        if ($legacy->hasColumn('invoices', 'shop_order_id')) {
            // A webshop invoice of the old app points at its order as `web:<id>`.
            $pairs = [];
            foreach ($legacy->table('invoices')->where('tenant_id', $legacyTenantId)->where('shop_order_id', 'like', 'web:%')->get(['id', 'shop_order_id']) as $old) {
                $pairs[LegacyValue::id($old->id)] = LegacyValue::id(substr(LegacyValue::text($old->shop_order_id, 80), 4));
            }
            $filled += self::fill('invoices', 'web_order_id', 'web_orders', $pairs, $tenantId);
        }

        return $filled;
    }

    /**
     * Sets `column` for the rows that have it empty and whose parent exists.
     *
     * @param  array<string, string>  $pairs  row id => parent id from the old app
     */
    private static function fill(string $table, string $column, string $parent, array $pairs, string $tenantId): int
    {
        if ($pairs === []) {
            return 0;
        }
        $parents = self::existing($parent, $tenantId);
        $byParent = [];
        foreach (DB::table($table)->where('tenant_id', $tenantId)->whereNull($column)->pluck('id') as $id) {
            $parentId = $pairs[LegacyValue::id($id)] ?? '';
            if ($parentId !== '' && isset($parents[$parentId])) {
                $byParent[$parentId][] = LegacyValue::id($id);
            }
        }
        $filled = 0;
        foreach ($byParent as $parentId => $ids) {
            foreach (array_chunk($ids, 500) as $chunk) {
                $filled += DB::table($table)->where('tenant_id', $tenantId)->whereIn('id', $chunk)->whereNull($column)->update([$column => $parentId]);
            }
        }

        return $filled;
    }
}
