<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Log of what stayed on backorder at a pick (TAK-0023): per order line the pieces that were not shipped, the reason,
 * who picked and, when the stock turned out wrong, the stock before and after the correction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_order_backorder_log', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('web_order_id')->constrained('web_orders')->cascadeOnDelete();
            $table->foreignUuid('web_order_line_id')->constrained('web_order_lines')->cascadeOnDelete();
            $table->integer('qty');
            $table->string('reason', 30);
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name', 120)->default('');
            $table->integer('stock_before')->nullable();
            $table->integer('stock_after')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['tenant_id', 'web_order_id']);
            $table->index(['tenant_id', 'created_at']);
        });
        DB::statement("ALTER TABLE web_order_backorder_log ADD CONSTRAINT web_order_backorder_log_reason_check CHECK (reason in ('onvoldoende_voorraad', 'voorraad_klopte_niet'))");
        DB::statement('ALTER TABLE web_order_backorder_log ADD CONSTRAINT web_order_backorder_log_qty_check CHECK (qty > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('web_order_backorder_log');
    }
};
