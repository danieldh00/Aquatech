<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Specifications that the AI found wait here as drafts (name, value, source, quote) until an admin accepts them
 * (Melding: TAK-0311, S-04). Only adds a column, so the previous version keeps working; accepted ones move to
 * articles.specifications, which the shop reads.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->jsonb('specifications_draft')->default('[]');
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn('specifications_draft');
        });
    }
};
