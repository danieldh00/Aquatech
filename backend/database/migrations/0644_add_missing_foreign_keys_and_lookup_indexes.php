<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Foreign keys and lookup indexes the audit found missing (Melding: TAK-0192, F-01/F-02/F-06/F-09). Links from invoices,
 * stock bookings and work orders to quotes, work orders, web orders and plans were plain uuid columns, so a hard delete
 * could leave orphans. Orphans are cleaned first (a link becomes empty, a reservation without owner goes), then the keys
 * are added DEFERRABLE (a restore may load in any order). Only adds constraints and indexes, so the previous version
 * keeps working.
 */
return new class extends Migration
{
    /** @var list<array{table: string, column: string, parent: string, on_delete: string}> */
    private const array KEYS = [
        ['table' => 'invoices', 'column' => 'quote_id', 'parent' => 'quotes', 'on_delete' => 'SET NULL'],
        ['table' => 'invoices', 'column' => 'work_order_id', 'parent' => 'work_orders', 'on_delete' => 'SET NULL'],
        ['table' => 'invoices', 'column' => 'web_order_id', 'parent' => 'web_orders', 'on_delete' => 'SET NULL'],
        ['table' => 'invoices', 'column' => 'web_order_shipment_id', 'parent' => 'web_order_shipments', 'on_delete' => 'SET NULL'],
        ['table' => 'invoices', 'column' => 'web_return_id', 'parent' => 'web_returns', 'on_delete' => 'SET NULL'],
        ['table' => 'invoices', 'column' => 'web_order_change_id', 'parent' => 'web_order_changes', 'on_delete' => 'SET NULL'],
        ['table' => 'stock_movements', 'column' => 'work_order_id', 'parent' => 'work_orders', 'on_delete' => 'SET NULL'],
        ['table' => 'work_orders', 'column' => 'quote_id', 'parent' => 'quotes', 'on_delete' => 'SET NULL'],
        ['table' => 'work_orders', 'column' => 'plan_id', 'parent' => 'plans', 'on_delete' => 'SET NULL'],
        ['table' => 'quotes', 'column' => 'plan_id', 'parent' => 'plans', 'on_delete' => 'SET NULL'],
        ['table' => 'stock_reservations', 'column' => 'work_order_id', 'parent' => 'work_orders', 'on_delete' => 'CASCADE'],
        ['table' => 'stock_reservations', 'column' => 'web_order_id', 'parent' => 'web_orders', 'on_delete' => 'CASCADE'],
    ];

    /** @var list<array{name: string, table: string, columns: string, where: string}> */
    private const array INDEXES = [
        ['name' => 'invoices_quote_lookup', 'table' => 'invoices', 'columns' => 'tenant_id, quote_id', 'where' => 'quote_id IS NOT NULL'],
        ['name' => 'invoices_work_order_lookup', 'table' => 'invoices', 'columns' => 'tenant_id, work_order_id', 'where' => 'work_order_id IS NOT NULL'],
        ['name' => 'articles_code_upper', 'table' => 'articles', 'columns' => 'tenant_id, upper(code)', 'where' => ''],
        ['name' => 'stock_layers_movement_lookup', 'table' => 'stock_layers', 'columns' => 'tenant_id, movement_id', 'where' => 'movement_id IS NOT NULL'],
        ['name' => 'invoice_lines_article_lookup', 'table' => 'invoice_lines', 'columns' => 'tenant_id, article_id', 'where' => 'article_id IS NOT NULL'],
        ['name' => 'quote_lines_article_lookup', 'table' => 'quote_lines', 'columns' => 'tenant_id, article_id', 'where' => 'article_id IS NOT NULL'],
        ['name' => 'work_order_materials_article_lookup', 'table' => 'work_order_materials', 'columns' => 'tenant_id, article_id', 'where' => 'article_id IS NOT NULL'],
        ['name' => 'stock_movements_user_lookup', 'table' => 'stock_movements', 'columns' => 'tenant_id, user_id', 'where' => 'user_id IS NOT NULL'],
        ['name' => 'work_order_hours_user_lookup', 'table' => 'work_order_hours', 'columns' => 'tenant_id, user_id', 'where' => 'user_id IS NOT NULL'],
    ];

    public function up(): void
    {
        foreach (self::KEYS as $key) {
            ['table' => $table, 'column' => $column, 'parent' => $parent, 'on_delete' => $onDelete] = $key;
            if ($onDelete === 'CASCADE') {
                DB::statement("DELETE FROM {$table} WHERE {$column} IS NOT NULL AND NOT EXISTS (SELECT 1 FROM {$parent} WHERE {$parent}.id = {$table}.{$column})");
            } else {
                DB::statement("UPDATE {$table} SET {$column} = NULL WHERE {$column} IS NOT NULL AND NOT EXISTS (SELECT 1 FROM {$parent} WHERE {$parent}.id = {$table}.{$column})");
            }
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$column}_foreign FOREIGN KEY ({$column}) REFERENCES {$parent} (id) ON DELETE {$onDelete} DEFERRABLE INITIALLY IMMEDIATE");
        }
        foreach (self::INDEXES as $index) {
            $where = $index['where'] === '' ? '' : ' WHERE '.$index['where'];
            DB::statement("CREATE INDEX IF NOT EXISTS {$index['name']} ON {$index['table']} ({$index['columns']}){$where}");
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $index) {
            DB::statement("DROP INDEX IF EXISTS {$index['name']}");
        }
        foreach (array_reverse(self::KEYS) as $key) {
            DB::statement("ALTER TABLE {$key['table']} DROP CONSTRAINT IF EXISTS {$key['table']}_{$key['column']}_foreign");
        }
    }
};
