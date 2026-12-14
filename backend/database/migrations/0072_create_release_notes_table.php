<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The version log in plain language ("Wat is nieuw in de app" on the page Nieuws). One row per version, kept up to date
 * from the release notes of the old app (`php artisan nieuws:versies-bijwerken`). `items` is a list of
 * {text, for?}: `for` holds the rights of which one is needed to see the item; without it everybody sees it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('release_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('version', 20);
            // major * 1e8 + minor * 1e4 + patch, so a plain sort puts 1.10.0 above 1.9.0.
            $table->unsignedBigInteger('ordering');
            $table->date('released_on');
            $table->string('title', 255);
            $table->jsonb('items');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'version']);
            $table->index(['tenant_id', 'ordering']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('release_notes');
    }
};
