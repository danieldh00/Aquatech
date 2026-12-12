<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stock counts (ADR 0030), as in the old application: a count freezes the list on a reference date, counters count
 * blind, the manager checks the differences and closes. Closing books every difference as a `telling` movement.
 * - stock_counts: the count (year count or interim), at most one running per organisation;
 * - stock_count_lines: the frozen list with the expected quantity and price per unit at freezing;
 * - stock_count_entries: every input, with its own client key so a repeated send is never counted twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_counts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('number', 20);
            $table->string('kind', 12);
            $table->string('status', 12)->default('tellen');
            $table->date('reference_date');
            $table->integer('reference_year');
            $table->timestampTz('frozen_at');
            // Locations of an interim count; empty = all.
            $table->jsonb('locations')->default('[]');
            // Recount needed from this difference in cents or percent; 0 = off.
            $table->bigInteger('threshold_cents')->default(5000);
            $table->smallInteger('threshold_pct')->default(10);
            $table->string('note', 300)->default('');
            $table->jsonb('summary')->default('{}');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('created_by_name', 120)->default('');
            $table->timestampTz('closed_at')->nullable();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('closed_by_name', 120)->default('');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'created_at']);
        });
        DB::statement("alter table stock_counts add constraint stock_counts_kind_check check (kind in ('jaar', 'tussentijds'))");
        DB::statement("alter table stock_counts add constraint stock_counts_status_check check (status in ('tellen', 'afgesloten', 'geannuleerd'))");
        DB::statement("create unique index stock_counts_open on stock_counts (tenant_id) where status = 'tellen'");
        DB::statement("create unique index stock_counts_year on stock_counts (tenant_id, reference_year) where status = 'afgesloten' and kind = 'jaar'");

        Schema::create('stock_count_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('count_id')->constrained('stock_counts')->cascadeOnDelete();
            $table->foreignUuid('article_id')->constrained('articles');
            $table->string('code', 40);
            $table->string('name', 200);
            $table->string('unit', 20)->default('st');
            $table->string('ean', 14)->default('');
            $table->string('location', 60)->default('');
            $table->decimal('expected_qty', 14, 4);
            $table->bigInteger('unit_cost_cents')->nullable();
            // fifo, inkoopprijs or onbekend.
            $table->string('cost_source', 12)->default('onbekend');
            $table->decimal('counted_qty', 14, 4)->nullable();
            $table->timestampTz('counted_at')->nullable();
            $table->foreignUuid('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('counted_by_name', 120)->default('');
            $table->string('status', 10)->default('open');
            // At closing: geteld, nul or ongewijzigd.
            $table->string('resolution', 12)->nullable();
            $table->decimal('expected_at_count', 14, 4)->nullable();
            $table->decimal('moved_since', 14, 4)->nullable();
            $table->decimal('difference', 14, 4)->nullable();
            $table->foreignUuid('movement_id')->nullable()->constrained('stock_movements');

            $table->unique(['tenant_id', 'count_id', 'article_id']);
            $table->index(['tenant_id', 'count_id', 'location', 'code']);
        });
        DB::statement("alter table stock_count_lines add constraint stock_count_lines_status_check check (status in ('open', 'geteld', 'hertellen'))");

        Schema::create('stock_count_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('count_id')->constrained('stock_counts')->cascadeOnDelete();
            $table->foreignUuid('line_id')->constrained('stock_count_lines')->cascadeOnDelete();
            $table->string('client_id', 64);
            $table->decimal('quantity', 14, 4);
            $table->timestampTz('counted_at');
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name', 120)->default('');

            $table->unique(['tenant_id', 'client_id']);
            $table->index(['tenant_id', 'count_id', 'line_id', 'counted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_count_entries');
        Schema::dropIfExists('stock_count_lines');
        Schema::dropIfExists('stock_counts');
    }
};
