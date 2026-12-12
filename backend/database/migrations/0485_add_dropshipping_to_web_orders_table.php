<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dropshipping with the customer's own packing slip (ADR 0093): the order goes straight to the customer's own client,
 * the customer's packing slip goes in the parcel instead of ours, and the shipping mail also goes to proof_email.
 * Only for a customer with an account, never for pickup.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->boolean('dropshipping')->default(false);
            $table->string('dropship_proof_email', 254)->nullable();
        });
        DB::statement('alter table web_orders add constraint web_orders_dropshipping_check check (not dropshipping or dropship_proof_email is not null)');
    }

    public function down(): void
    {
        DB::statement('alter table web_orders drop constraint if exists web_orders_dropshipping_check');
        Schema::table('web_orders', function (Blueprint $table) {
            $table->dropColumn(['dropshipping', 'dropship_proof_email']);
        });
    }
};
