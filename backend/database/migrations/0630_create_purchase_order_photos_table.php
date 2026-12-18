<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Photos of a purchase order (Melding: TAK-0036): the packing slip, the CMR and damage, made on the phone at the receipt
 * or on the order. Picture and thumbnail are encrypted (APP_KEY) and stored as text, so they travel with the database
 * back-ups, like the photos of a work order. Every photo has its own line in the logbook of the order (`event_id`).
 * Never read `image` or `thumb` in a list. Only adds, so the previous version still runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_order_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignUuid('event_id')->nullable()->constrained('purchase_order_events')->nullOnDelete();
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 12);
            $table->string('caption', 300)->default('');
            $table->string('mime', 20);
            $table->integer('width');
            $table->integer('height');
            $table->integer('size_bytes');
            $table->text('image');
            $table->text('thumb');
            $table->timestampsTz();

            $table->index(['tenant_id', 'purchase_order_id', 'created_at']);
            $table->index(['tenant_id', 'event_id']);
        });
        DB::statement("ALTER TABLE purchase_order_photos ADD CONSTRAINT purchase_order_photos_values_check CHECK (kind IN ('pakbon', 'cmr', 'schade') AND mime IN ('image/jpeg', 'image/png', 'image/webp'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_photos');
    }
};
