<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documents and legs of a shipment (Melding: TAK-0088, part of TAK-0033): PDFs kept with the shipment (encrypted, with
 * a flag for the ones that go with the transport order mail) and one row per leg of the journey with its own vessel.
 * Only adds tables, so the previous version still reads the database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->string('name', 200);
            $table->integer('size');
            $table->string('content_hash', 64);
            $table->text('data');
            $table->boolean('with_transport_order')->default(false);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'shipment_id']);
            $table->unique(['tenant_id', 'shipment_id', 'content_hash']);
        });

        Schema::create('shipment_legs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->smallInteger('position');
            $table->string('load_port', 80)->default('');
            $table->string('discharge_port', 80)->default('');
            $table->string('vessel', 80)->default('');
            $table->string('vessel_imo', 10)->default('');
            $table->date('departure_on')->nullable();
            $table->date('arrival_on')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'shipment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_legs');
        Schema::dropIfExists('shipment_documents');
    }
};
