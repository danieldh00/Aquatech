<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The access token of a guest order, encrypted with the app key (ADR 0048), only for the link in the confirmation
 * mail. The lookup keeps using guest_token_hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->text('guest_token_sealed')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->dropColumn('guest_token_sealed');
        });
    }
};
