<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What was learned from aanvragen (Melding: TAK-0627, ADR 0194). A lesson holds no customer data and stays when the aanvraag
 * is deleted after twelve months, so it keeps its own count. `words` holds the words of the message as PostgreSQL shortens
 * them, to find aanvragen with the same words; PostgreSQL fills it itself, so the previous version still runs. The table is new and small, so rewriting it takes no time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inquiry_lessons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('site', 30);
            $table->string('kind', 30);
            $table->string('question', 150);
            $table->string('lesson', 300);
            $table->unsignedInteger('uses')->default(0);
            $table->timestampsTz();

            $table->index(['tenant_id', 'uses']);
        });
        DB::statement('ALTER TABLE inquiry_lessons ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON inquiry_lessons USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");

        Schema::table('inquiries', function (Blueprint $table) {
            $table->foreignUuid('lesson_id')->nullable()->constrained('inquiry_lessons')->nullOnDelete();
            $table->index('lesson_id');
        });
        DB::statement("ALTER TABLE inquiries ADD COLUMN words tsvector GENERATED ALWAYS AS (to_tsvector('dutch'::regconfig, message)) STORED");
    }

    public function down(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->dropColumn('words');
            $table->dropConstrainedForeignId('lesson_id');
        });
        Schema::dropIfExists('inquiry_lessons');
    }
};
