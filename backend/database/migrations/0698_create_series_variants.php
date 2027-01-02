<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What an admin decided about a variant that a supplier PDF names and that was not under the main product (Melding: TAK-0639):
 * - without article_id: "Niet voeren", so it is not reported again for this main product;
 * - with article_id and temporary_code: added as a variant. As long as the article still has that code, it stays out of the webshop.
 * Only adds, so the previous version keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('series_variants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('group_id')->constrained('articles')->cascadeOnDelete();
            $table->string('name', 120);
            $table->foreignUuid('article_id')->nullable()->constrained('articles')->cascadeOnDelete();
            $table->string('temporary_code', 40)->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'group_id']);
            $table->index('group_id');
            $table->unique('article_id');
        });
        DB::statement('ALTER TABLE series_variants ADD CONSTRAINT series_variants_added_check CHECK ((article_id IS NULL) = (temporary_code IS NULL))');
        DB::statement('CREATE UNIQUE INDEX series_variants_unstocked_unique ON series_variants (tenant_id, group_id, lower(name)) WHERE article_id IS NULL');
        DB::statement('ALTER TABLE series_variants ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON series_variants USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");
    }

    public function down(): void
    {
        Schema::dropIfExists('series_variants');
    }
};
