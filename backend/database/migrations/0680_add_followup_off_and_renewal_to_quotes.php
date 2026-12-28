<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two marks on a quote (Melding: TAK-0541): no reminder for this one quote, and the moment the customer asked for a new
 * quote on the expired page. Only adds columns with a default, so the previous version still runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->boolean('followup_off')->default(false);
            $table->timestampTz('renewal_requested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropColumn(['followup_off', 'renewal_requested_at']);
        });
    }
};
