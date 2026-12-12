<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When the shipping mail of a shipment went out (ADR 0059). Empty = not yet; the scheduler mails a shipment once it
 * has its track & trace code, or without one after a while.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_order_shipments', function (Blueprint $table) {
            $table->timestampTz('mail_sent_at')->nullable();
            $table->index(['tenant_id', 'mail_sent_at']);
        });
    }

    public function down(): void
    {
        Schema::table('web_order_shipments', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'mail_sent_at']);
            $table->dropColumn('mail_sent_at');
        });
    }
};
