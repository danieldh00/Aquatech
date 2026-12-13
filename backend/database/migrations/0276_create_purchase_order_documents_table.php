<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The supplier document (order confirmation, pro forma or invoice) kept with a purchase order or receipt slip
 * (Melding: TAK-0021): one PDF per order, stored encrypted like the other uploads. Only adds a table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_order_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->string('name', 200);
            $table->integer('size');
            $table->string('content_hash', 64);
            $table->text('data');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_documents');
    }
};
