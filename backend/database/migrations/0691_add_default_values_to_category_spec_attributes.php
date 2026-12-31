<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The optional default value of an attribute in a category (Melding: TAK-0629), in the form of article_spec_values.values.
 * Null = no default here; a parent category may still have one. Nullable, so the previous version keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('category_spec_attributes', function (Blueprint $table) {
            $table->jsonb('default_values')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('category_spec_attributes', function (Blueprint $table) {
            $table->dropColumn('default_values');
        });
    }
};
