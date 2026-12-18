<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Transport orders of a shipment (Melding: TAK-0088, part of TAK-0033): an order to a carrier for one leg of the
 * transport, with the expected price and, once the carrier's invoice is in, the real amount. Only adds a table, so the
 * previous version still reads the database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_transport_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->foreignUuid('supplier_id')->constrained('suppliers');
            $table->string('number', 20);
            $table->string('status', 20)->default('concept');
            $table->string('service', 200)->default('');
            $table->integer('amount_cents')->default(0);
            $table->integer('invoiced_cents')->nullable();
            $table->string('pickup_location', 200)->default('');
            $table->string('pickup_times', 200)->default('');
            $table->text('delivery_to')->default('');
            $table->string('delivery_times', 200)->default('');
            $table->text('notes')->default('');
            $table->timestampTz('mail_sent_at')->nullable();
            $table->string('mail_sent_to', 400)->default('');
            $table->foreignUuid('mail_sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'shipment_id']);
        });
        DB::statement("alter table shipment_transport_orders add constraint shipment_transport_orders_status_check check (status in ('concept', 'verstuurd', 'gefactureerd', 'geannuleerd'))");
        DB::statement('alter table shipment_transport_orders add constraint shipment_transport_orders_amount_check check (amount_cents >= 0 and (invoiced_cents is null or invoiced_cents >= 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_transport_orders');
    }
};
