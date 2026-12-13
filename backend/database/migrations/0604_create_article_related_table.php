<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Past bij": articles a person links to another article for the webshop (module gerelateerde-artikelen).
 * Links belong to the article group or loose article, never to a sub-article.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_related', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignUuid('related_id')->constrained('articles')->cascadeOnDelete();
            $table->smallInteger('sort')->default(0);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'article_id', 'related_id']);
            $table->index(['tenant_id', 'related_id']);
        });
        DB::statement('alter table article_related add constraint article_related_not_self check (article_id <> related_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('article_related');
    }
};
