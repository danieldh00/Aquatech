<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A purchase price of an article that takes effect on a later date (Melding: TAK-0092): the bulk price change with an
 * effective date. At most one per article; the hourly round applies it. Only adds a table, so the previous version
 * still reads the database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_cost_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->date('effective_on');
            $table->bigInteger('cost_price_cents');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'article_id']);
            $table->index(['tenant_id', 'effective_on']);
        });
        DB::statement('alter table article_cost_changes add constraint article_cost_changes_cost_check check (cost_price_cents > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('article_cost_changes');
    }
};
