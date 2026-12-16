<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Recent vastgelegd" on the start screen of the mobile app (Melding: TAK-0036) reads the newest conversations and photos
 * of the whole organisation; this index keeps that fast as the logbook grows. Only adds.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_order_events', function (Blueprint $table) {
            $table->index(['tenant_id', 'kind', 'occurred_at'], 'purchase_order_events_tenant_kind_occurred');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_order_events', function (Blueprint $table) {
            $table->dropIndex('purchase_order_events_tenant_kind_occurred');
        });
    }
};
