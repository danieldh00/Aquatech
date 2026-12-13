<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Purchase orders for a customer order and the mail to the supplier (Melding: TAK-0022, ADR 0128).
 *
 * - `web_order_id`: the customer order the purchase order was prepared for (origin `klantorder`). No foreign key: the
 *   web orders table is created later in the sequence (block 0470); the order is looked up within the tenant.
 * - `delivery_kind` (`klant`, `magazijn`, `anders`) and `delivery_to` (the address as it goes on the PDF and in the
 *   mail, so a later change of the customer order does not change what was sent).
 * - `tracking_code` of the supplier, with when it was entered and when the customer got it by mail (once per code).
 * - `mail_sent_at`, `mail_sent_to`, `mail_sent_by`: the last time the order was mailed to the supplier.
 *
 * One open purchase order per customer order and supplier. Only adds, so the previous version still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->uuid('web_order_id')->nullable();
            $table->string('delivery_kind', 10)->default('');
            $table->jsonb('delivery_to')->nullable();
            $table->string('tracking_code', 60)->default('');
            $table->timestampTz('tracking_at')->nullable();
            $table->timestampTz('tracking_mailed_at')->nullable();
            $table->timestampTz('mail_sent_at')->nullable();
            $table->string('mail_sent_to', 400)->default('');
            $table->uuid('mail_sent_by')->nullable();
        });
        DB::statement('alter table purchase_orders drop constraint purchase_orders_origin_check');
        DB::statement("alter table purchase_orders add constraint purchase_orders_origin_check check (origin in ('handmatig', 'voorstel', 'ontvangst', 'klantorder'))");
        DB::statement("alter table purchase_orders add constraint purchase_orders_delivery_kind_check check (delivery_kind in ('', 'klant', 'magazijn', 'anders'))");
        DB::statement('create index purchase_orders_web_order on purchase_orders (tenant_id, web_order_id) where web_order_id is not null');
        DB::statement("create unique index purchase_orders_web_order_supplier on purchase_orders (tenant_id, web_order_id, supplier_id) where web_order_id is not null and status <> 'geannuleerd'");
    }

    public function down(): void
    {
        DB::statement('drop index if exists purchase_orders_web_order_supplier');
        DB::statement('drop index if exists purchase_orders_web_order');
        DB::statement('alter table purchase_orders drop constraint if exists purchase_orders_delivery_kind_check');
        DB::statement("update purchase_orders set origin = 'handmatig' where origin = 'klantorder'");
        DB::statement('alter table purchase_orders drop constraint purchase_orders_origin_check');
        DB::statement("alter table purchase_orders add constraint purchase_orders_origin_check check (origin in ('handmatig', 'voorstel', 'ontvangst'))");
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['web_order_id', 'delivery_kind', 'delivery_to', 'tracking_code', 'tracking_at', 'tracking_mailed_at', 'mail_sent_at', 'mail_sent_to', 'mail_sent_by']);
        });
    }
};
