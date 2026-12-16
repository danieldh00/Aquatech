<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Changing an order afterwards (TAK-0041): the change log of an order (who, when, what) and the switch that lets staff
 * lock an order for changes by the customer. Only adds, so the previous version still reads the tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->boolean('customer_edit_allowed')->default(true);
        });
        Schema::create('web_order_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('web_order_id')->constrained('web_orders')->cascadeOnDelete();
            $table->string('actor_kind', 10);
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name', 120)->default('');
            $table->jsonb('summary');
            $table->integer('total_before_cents');
            $table->integer('total_after_cents');
            $table->timestampsTz();

            $table->index(['tenant_id', 'web_order_id', 'created_at']);
        });
        Schema::table('web_order_lines', function (Blueprint $table) {
            $table->foreignUuid('added_by_change_id')->nullable()->constrained('web_order_changes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('web_order_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('added_by_change_id');
        });
        Schema::dropIfExists('web_order_changes');
        Schema::table('web_orders', function (Blueprint $table) {
            $table->dropColumn('customer_edit_allowed');
        });
    }
};
