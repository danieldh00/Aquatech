<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The general terms (PDF) per kind of quote (ADR 0175, Melding: TAK-0400). A replaced file stays: the acceptance of a
 * quote names the version the customer agreed to, and that version must still open. Only adds a table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quote_terms_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('kind', 20);
            $table->integer('version');
            $table->string('name', 200);
            $table->integer('size');
            $table->string('content_hash', 64);
            $table->text('data');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'kind', 'version']);
        });
        DB::statement("ALTER TABLE quote_terms_files ADD CONSTRAINT quote_terms_files_values_check CHECK (kind IN ('handel', 'installatie') AND version > 0)");
        DB::statement('ALTER TABLE quote_terms_files ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON quote_terms_files USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_terms_files');
    }
};
