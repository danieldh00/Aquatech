<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * News messages of the organisation (page Nieuws). The author's name is kept with the message, so it still
 * reads right after the account is removed (author_id then becomes null).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('title', 120);
            $table->text('body');
            // medewerkers: only staff; iedereen: staff and customers.
            $table->string('audience', 20);
            $table->boolean('pinned')->default(false);
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name', 255);
            $table->timestampTz('published_at');
            $table->timestampsTz();

            $table->index(['tenant_id', 'published_at']);
        });

        DB::statement("alter table news add constraint news_audience_check check (audience in ('medewerkers', 'iedereen'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('news');
    }
};
