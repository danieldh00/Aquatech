<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the AI found last in the PDFs of a main product (Melding: TAK-0639), so the missing variants are still there when the
 * article is opened again, without a new request. One row per main product; a new reading replaces it.
 * Only adds, so the previous version keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('series_readings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('group_id')->constrained('articles')->cascadeOnDelete();
            $table->jsonb('answer');
            $table->jsonb('files');
            $table->jsonb('documents');
            $table->jsonb('articles');
            $table->timestampTz('read_at');
            $table->timestampsTz();

            $table->index('tenant_id');
            $table->unique('group_id');
        });
        DB::statement('ALTER TABLE series_readings ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON series_readings USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");
    }

    public function down(): void
    {
        Schema::dropIfExists('series_readings');
    }
};
