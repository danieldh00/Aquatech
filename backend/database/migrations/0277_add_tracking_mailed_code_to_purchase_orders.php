<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The tracking code that was last mailed to the customer (ADR 0128), so clearing and typing the same code again
 * never mails it twice. Only adds; existing mailed orders get their current code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->string('tracking_mailed_code', 60)->default('');
        });
        DB::table('purchase_orders')->whereNotNull('tracking_mailed_at')->update(['tracking_mailed_code' => DB::raw('tracking_code')]);
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn('tracking_mailed_code');
        });
    }
};
