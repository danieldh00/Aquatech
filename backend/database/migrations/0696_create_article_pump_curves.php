<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pump curves (Melding: TAK-0637):
 * - item_categories.pump_curve: articles of this category and the categories below it have a pump curve.
 * - article_pump_curves: the measuring points of one article, a list of {"flow": m³ per hour, "head": metres} sorted by
 *   flow. One row per article, a sub-article has its own. Structured, so the irrigation planner can use them later.
 * Only adds, so the previous version keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_categories', function (Blueprint $table) {
            $table->boolean('pump_curve')->default(false);
        });
        Schema::create('article_pump_curves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->jsonb('points');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'article_id']);
            $table->index('article_id');
        });
        DB::statement('ALTER TABLE article_pump_curves ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON article_pump_curves USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");
    }

    public function down(): void
    {
        Schema::dropIfExists('article_pump_curves');
        Schema::table('item_categories', function (Blueprint $table) {
            $table->dropColumn('pump_curve');
        });
    }
};
