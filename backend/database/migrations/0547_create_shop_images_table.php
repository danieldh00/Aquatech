<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pictures uploaded in Beheer > Webshop-inhoud for blocks and pages (ADR 0138), encrypted with the app key. At most
 * 100 per organisation and 4 MB each (checked by the app); content refers to one as `media:<id>`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_images', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('name', 80);
            $table->string('mime', 20);
            $table->integer('width');
            $table->integer('height');
            $table->integer('size_bytes');
            $table->text('data');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'created_at']);
        });

        DB::statement("alter table shop_images add constraint shop_images_mime_check check (mime in ('image/jpeg', 'image/png', 'image/webp'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_images');
    }
};
