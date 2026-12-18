<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invoices and web orders can go to the archive (Beheer > Archief, Melding: TAK-0125), like plans, quotes, work orders
 * and customers: `archived_at` hides them from the lists without deleting anything.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['invoices', 'web_orders'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->timestampTz('archived_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['invoices', 'web_orders'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('archived_at');
            });
        }
    }
};
