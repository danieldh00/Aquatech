<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An explanation for customers per attribute, shown behind a "?" in the webshop (Melding: TAK-0632). Empty = no "?".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spec_attributes', function (Blueprint $table) {
            $table->text('customer_help')->default('');
        });
    }

    public function down(): void
    {
        Schema::table('spec_attributes', function (Blueprint $table) {
            $table->dropColumn('customer_help');
        });
    }
};
