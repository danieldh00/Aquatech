<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The customer's own packing slip of a dropshipping order (ADR 0093): one PDF per order, encrypted with the
 * application key in `data` (load it only for the PDF itself). printed_at is set when the orderpick app takes it for
 * a parcel; after that the customer can no longer change it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_order_slips', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('web_order_id')->constrained('web_orders')->cascadeOnDelete();
            $table->string('name', 160);
            $table->smallInteger('pages');
            $table->integer('size');
            $table->char('content_hash', 64);
            $table->text('data');
            $table->timestampTz('printed_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'web_order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('web_order_slips');
    }
};
