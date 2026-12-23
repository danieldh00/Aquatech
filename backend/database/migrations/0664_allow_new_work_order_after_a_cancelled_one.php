<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A sales order or quote with only a cancelled work order can get a new one (Melding: TAK-0404): the indexes that allow one
 * live work order per order and per quote no longer count cancelled ones. They only allow more, so the previous version
 * still runs. Was 0663 for a moment, a number already taken; running it again on a database that has it changes nothing.
 */
return new class extends Migration
{
    private const array INDEXES = [
        'work_orders_web_order_live' => ['columns' => 'web_order_id', 'parent' => 'web_order_id'],
        'work_orders_one_per_quote' => ['columns' => 'tenant_id, quote_id', 'parent' => 'quote_id'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => ['columns' => $columns, 'parent' => $parent]) {
            // contract: only allows more rows; the previous version still runs.
            DB::statement("DROP INDEX IF EXISTS {$name}");
            DB::statement("CREATE UNIQUE INDEX {$name} ON work_orders ({$columns}) WHERE {$parent} IS NOT NULL AND deleted_at IS NULL AND status <> 'geannuleerd'");
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $name => ['columns' => $columns, 'parent' => $parent]) {
            DB::statement("DROP INDEX IF EXISTS {$name}");
            // The old index holds one row per parent: a cancelled work order lets go of a parent that has another one.
            DB::statement("UPDATE work_orders SET {$parent} = NULL WHERE status = 'geannuleerd' AND deleted_at IS NULL AND EXISTS (SELECT 1 FROM work_orders other WHERE other.{$parent} = work_orders.{$parent} AND other.id <> work_orders.id AND other.deleted_at IS NULL AND (other.status <> 'geannuleerd' OR other.id > work_orders.id))");
            DB::statement("CREATE UNIQUE INDEX {$name} ON work_orders ({$columns}) WHERE {$parent} IS NOT NULL AND deleted_at IS NULL");
        }
    }
};
