<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shipments of sales orders that do not go by courier (Melding: TAK-0034): an external carrier or own transport, with
 * the delivery details, a status the customer is mailed about, and the transport orders / price requests to carriers.
 * A transport order can now belong to a sales shipment instead of a purchase shipment (`shipment_id` becomes nullable,
 * exactly one of the two is filled) and has a kind: order or price request.
 *
 * Adds tables and columns, widens the status check and relaxes one NOT NULL (`contract:` the previous version never makes rows without a
 * `shipment_id`, so it keeps reading what it wrote).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_shipments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            // Exactly one of the two: an order, or a sales quote for a potential order (price requests only, no customer mails).
            $table->foreignUuid('web_order_id')->nullable()->constrained('web_orders')->cascadeOnDelete();
            $table->foreignUuid('quote_id')->nullable()->constrained('quotes')->cascadeOnDelete();
            $table->string('number', 20);
            $table->string('transport_mode', 20)->default('transporteur');
            $table->string('status', 20)->default('ingepland');
            $table->text('pickup_address')->default('');
            $table->text('delivery_address')->default('');
            $table->string('contact_name', 120)->default('');
            $table->string('contact_phone', 40)->default('');
            $table->string('delivery_times', 200)->default('');
            $table->boolean('unload_tail_lift')->default(false);
            $table->boolean('unload_crane')->default(false);
            $table->boolean('unload_forklift')->default(false);
            $table->string('size_weight', 200)->default('');
            $table->date('planned_on')->nullable();
            $table->string('window_from', 5)->default('');
            $table->string('window_to', 5)->default('');
            $table->string('tracking_url', 400)->default('');
            $table->boolean('mail_planned')->default(true);
            $table->boolean('mail_underway')->default(true);
            $table->boolean('mail_rescheduled')->default(true);
            $table->boolean('mail_delivered')->default(true);
            $table->timestampTz('delivered_at')->nullable();
            $table->text('notes')->default('');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'web_order_id']);
            $table->index(['tenant_id', 'quote_id']);
            $table->index(['tenant_id', 'status']);
        });
        DB::statement("alter table sales_shipments add constraint sales_shipments_status_check check (status in ('ingepland', 'onderweg', 'afgeleverd', 'geannuleerd'))");
        DB::statement('alter table sales_shipments add constraint sales_shipments_source_check check (num_nonnulls(web_order_id, quote_id) = 1)');
        DB::statement("alter table sales_shipments add constraint sales_shipments_mode_check check (transport_mode in ('transporteur', 'eigen'))");

        // One row per customer mail that was sent, so a moment is never mailed twice for the same planned date.
        Schema::create('sales_shipment_mails', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('sales_shipment_id')->constrained('sales_shipments')->cascadeOnDelete();
            $table->string('moment', 20);
            $table->string('sent_to', 320);
            $table->string('planned_key', 40)->default('');
            $table->timestampsTz();

            $table->index(['tenant_id', 'sales_shipment_id']);
            $table->unique(['sales_shipment_id', 'moment', 'planned_key']);
        });

        Schema::table('shipment_transport_orders', function (Blueprint $table) {
            $table->foreignUuid('sales_shipment_id')->nullable()->constrained('sales_shipments')->cascadeOnDelete();
            $table->string('kind', 20)->default('opdracht');
            $table->index(['tenant_id', 'sales_shipment_id']);
        });
        DB::statement('alter table shipment_transport_orders alter column shipment_id drop not null');
        // A price request has its own statuses: asked, answered (price entered), and closed because another carrier was chosen.
        DB::statement('alter table shipment_transport_orders drop constraint if exists shipment_transport_orders_status_check');
        DB::statement("alter table shipment_transport_orders add constraint shipment_transport_orders_status_check check (status in ('concept', 'verstuurd', 'gefactureerd', 'geannuleerd', 'prijsaanvraag', 'offerte_ontvangen', 'niet_gekozen'))");
        DB::statement("alter table shipment_transport_orders add constraint shipment_transport_orders_kind_check check (kind in ('opdracht', 'prijsaanvraag'))");
        DB::statement('alter table shipment_transport_orders add constraint shipment_transport_orders_parent_check check ((shipment_id is null) <> (sales_shipment_id is null))');
    }

    public function down(): void
    {
        DB::statement('alter table shipment_transport_orders drop constraint if exists shipment_transport_orders_parent_check');
        DB::statement('alter table shipment_transport_orders drop constraint if exists shipment_transport_orders_kind_check');
        DB::statement('delete from shipment_transport_orders where shipment_id is null');
        DB::statement("update shipment_transport_orders set status = 'concept' where status in ('prijsaanvraag', 'offerte_ontvangen', 'niet_gekozen')");
        DB::statement('alter table shipment_transport_orders drop constraint if exists shipment_transport_orders_status_check');
        DB::statement("alter table shipment_transport_orders add constraint shipment_transport_orders_status_check check (status in ('concept', 'verstuurd', 'gefactureerd', 'geannuleerd'))");
        DB::statement('alter table shipment_transport_orders alter column shipment_id set not null');
        Schema::table('shipment_transport_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sales_shipment_id');
            $table->dropColumn('kind');
        });
        Schema::dropIfExists('sales_shipment_mails');
        Schema::dropIfExists('sales_shipments');
    }
};
