<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The content of the webshop that Beheer edits (ADR 0138): the blocks of the start page (`site`), the menu tree (`menu`)
 * and the pages (`page:<slug>`). Each part keeps a draft, the published version and the version before it, as in the
 * old app. The shop only shows what is published; without a published version the defaults of the shop apply.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_content', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('key', 80);
            $table->jsonb('draft')->nullable();
            $table->jsonb('published')->nullable();
            $table->jsonb('previous')->nullable();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'key']);
        });

        DB::statement("alter table shop_content add constraint shop_content_key_check check (key in ('site', 'menu') or key ~ '^page:[a-z0-9][a-z0-9-]{1,58}[a-z0-9]$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_content');
    }
};
