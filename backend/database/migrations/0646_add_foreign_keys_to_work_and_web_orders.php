<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Foreign keys on the links to work orders, web orders and their parts that 0644 left out (Melding: TAK-0199,
 * audit F-01). These were plain uuid columns because their parent tables are created later in the sequence; the
 * old-data importers now write parent rows first, so the keys hold.
 *
 * Production safety: orphans (a link to a row that no longer exists) are cleaned first. Nothing is lost: every row
 * that is deleted (whole row) or whose link is emptied (old value) is copied to `fk_orphans` first, so it can be traced
 * and put back by hand; the monitoring shows the count (check `koppelingen-opgeruimd`). A reservation without its order
 * is deleted: it held stock for an order that does not exist, so freeing it makes the available stock right (a
 * reservation needs exactly one owner, so it cannot stay without one). Every other link becomes empty. Keys are added
 * NOT VALID and then validated, and DEFERRABLE (a restore may load in any order). The migration runs in one
 * transaction, so the locks of all keys are held until it ends; the tables are small and the update runs in
 * maintenance mode, so that is accepted. Only adds constraints, so the previous app version keeps working.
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
        // Kept on rollback (down), so the copies of cleaned rows are never lost; a second run adds to it.
        if (! Schema::hasTable('fk_orphans')) {
            Schema::create('fk_orphans', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('tenant_id')->constrained('tenants');
                $table->string('migration', 10);
                $table->string('table_name', 60);
                $table->string('column_name', 60);
                $table->uuid('row_id');
                $table->string('action', 10);
                $table->jsonb('old_values');
                $table->timestampTz('created_at');

                $table->index(['tenant_id', 'created_at']);
            });
            DB::statement("ALTER TABLE fk_orphans ADD CONSTRAINT fk_orphans_action_check CHECK (action IN ('deleted', 'emptied'))");
        }

        foreach (self::KEYS as $key) {
            ['table' => $table, 'column' => $column, 'parent' => $parent, 'on_delete' => $onDelete] = $key;
            $orphan = "{$column} IS NOT NULL AND NOT EXISTS (SELECT 1 FROM {$parent} WHERE {$parent}.id = {$table}.{$column})";
            $kept = $onDelete === 'CASCADE' ? "'deleted', to_jsonb({$table}.*)" : "'emptied', jsonb_build_object('{$column}', {$table}.{$column})";
            DB::statement("INSERT INTO fk_orphans (id, tenant_id, migration, table_name, column_name, row_id, action, old_values, created_at)
                SELECT gen_random_uuid(), {$table}.tenant_id, '0646', '{$table}', '{$column}', {$table}.id, {$kept}, now() FROM {$table} WHERE {$orphan}");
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
