<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Foreign keys on the links to work orders, web orders and their parts that 0644 left out (Melding: TAK-0199,
 * audit F-01). These were plain uuid columns because their parent tables are created later in the sequence; the
 * old-data importers now write parent rows first, so the keys hold.
 *
 * Production safety: orphans (a link to a row that no longer exists) are cleaned first. The count per column goes
 * to the log so they can be traced afterwards. A reservation without its order is deleted (a reservation needs
 * exactly one owner); every other link becomes empty. Keys are added NOT VALID and then validated, so the write
 * lock is short, and DEFERRABLE (a restore may load in any order). Only adds constraints, so the previous app
 * version keeps working.
 *
 * Deliberately left without a key: `plan_history.plan_id` (the history keeps the 'verwijderd' line of a deleted plan).
 */
return new class extends Migration
{
    /** @var list<array{table: string, column: string, parent: string, on_delete: string}> */
    private const array KEYS = [
        ['table' => 'invoices', 'column' => 'work_order_id', 'parent' => 'work_orders', 'on_delete' => 'SET NULL'],
        ['table' => 'invoices', 'column' => 'web_order_id', 'parent' => 'web_orders', 'on_delete' => 'SET NULL'],
        ['table' => 'invoices', 'column' => 'web_order_shipment_id', 'parent' => 'web_order_shipments', 'on_delete' => 'SET NULL'],
        ['table' => 'invoices', 'column' => 'web_return_id', 'parent' => 'web_returns', 'on_delete' => 'SET NULL'],
        ['table' => 'invoices', 'column' => 'web_order_change_id', 'parent' => 'web_order_changes', 'on_delete' => 'SET NULL'],
        ['table' => 'stock_reservations', 'column' => 'work_order_id', 'parent' => 'work_orders', 'on_delete' => 'CASCADE'],
        ['table' => 'stock_reservations', 'column' => 'web_order_id', 'parent' => 'web_orders', 'on_delete' => 'CASCADE'],
        ['table' => 'stock_movements', 'column' => 'work_order_id', 'parent' => 'work_orders', 'on_delete' => 'SET NULL'],
        ['table' => 'purchase_orders', 'column' => 'web_order_id', 'parent' => 'web_orders', 'on_delete' => 'SET NULL'],
        ['table' => 'work_orders', 'column' => 'quote_id', 'parent' => 'quotes', 'on_delete' => 'SET NULL'],
        ['table' => 'work_orders', 'column' => 'plan_id', 'parent' => 'plans', 'on_delete' => 'SET NULL'],
    ];

    public function up(): void
    {
        foreach (self::KEYS as $key) {
            ['table' => $table, 'column' => $column, 'parent' => $parent, 'on_delete' => $onDelete] = $key;
            $orphan = "{$column} IS NOT NULL AND NOT EXISTS (SELECT 1 FROM {$parent} WHERE {$parent}.id = {$table}.{$column})";
            $cleaned = $onDelete === 'CASCADE'
                ? DB::delete("DELETE FROM {$table} WHERE {$orphan}")
                : DB::update("UPDATE {$table} SET {$column} = NULL WHERE {$orphan}");
            if ($cleaned > 0) {
                Log::warning('Migration 0646: orphan links cleaned', ['table' => $table, 'column' => $column, 'rows' => $cleaned, 'action' => $onDelete === 'CASCADE' ? 'deleted' : 'emptied']);
            }
            $name = "{$table}_{$column}_foreign";
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} FOREIGN KEY ({$column}) REFERENCES {$parent} (id) ON DELETE {$onDelete} DEFERRABLE INITIALLY IMMEDIATE NOT VALID");
            DB::statement("ALTER TABLE {$table} VALIDATE CONSTRAINT {$name}");
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::KEYS) as $key) {
            DB::statement("ALTER TABLE {$key['table']} DROP CONSTRAINT IF EXISTS {$key['table']}_{$key['column']}_foreign");
        }
    }
};
