<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aanvragen that a site passes on (Melding: TAK-0622, ADR 0191): its own key of the aanvraag, so the same one never comes
 * in twice, the address, and the photo of a quote request (encrypted with APP_KEY, stored as text like the photos of a
 * melding; never read `image` in a list). Only adds, so the previous version still runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->string('site_key', 64)->nullable();
            $table->string('address', 255)->default('');
            $table->unique(['tenant_id', 'site', 'site_key']);
        });

        Schema::create('inquiry_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('inquiry_id')->constrained('inquiries')->cascadeOnDelete();
            $table->string('mime', 20);
            $table->integer('size_bytes');
            $table->text('image');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'inquiry_id']);
        });
        DB::statement("ALTER TABLE inquiry_photos ADD CONSTRAINT inquiry_photos_mime_check CHECK (mime IN ('image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/heic'))");
        DB::statement('ALTER TABLE inquiry_photos ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON inquiry_photos USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiry_photos');
        Schema::table('inquiries', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'site', 'site_key']);
            $table->dropColumn(['site_key', 'address']);
        });
    }
};
