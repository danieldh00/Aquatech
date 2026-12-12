<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pictures and PDFs of an article (ADR 0041).
 * - article_images: one picture per article. The bytes are encrypted (APP_KEY) and stored as text in the database,
 *   so they travel with the database back-ups (as in the old application).
 * - article_documents: supplier PDFs (data sheets); `public` = may be offered for download in the shop.
 * Neither table is ever read with its `data` column in a list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_images', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('mime', 20);
            $table->integer('width');
            $table->integer('height');
            $table->integer('size_bytes');
            $table->string('content_hash', 64);
            $table->text('data');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'article_id']);
        });
        DB::statement("alter table article_images add constraint article_images_mime_check check (mime in ('image/jpeg', 'image/png', 'image/webp'))");

        Schema::create('article_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->string('name', 160);
            $table->integer('size_bytes');
            $table->string('content_hash', 64);
            $table->boolean('public')->default(false);
            $table->text('data');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'article_id', 'content_hash']);
            $table->index(['tenant_id', 'article_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_documents');
        Schema::dropIfExists('article_images');
    }
};
