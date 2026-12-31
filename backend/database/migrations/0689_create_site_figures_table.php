<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The latest figures a site sent (Melding: TAK-0628, ADR 0195): one row per site and kind, replaced each time. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_figures', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('site', 30);
            $table->string('kind', 20);
            $table->jsonb('figures');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'site', 'kind']);
        });
        DB::statement('ALTER TABLE site_figures ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON site_figures USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");
    }

    public function down(): void
    {
        Schema::dropIfExists('site_figures');
    }
};
