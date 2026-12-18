<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales orders that are saved as a concept (TAK-0040): the form as the employee filled it in, as JSON. A concept is
 * not an order: it has no number, reserves no stock and is not in the order list, so a discarded concept leaves no
 * gap in the VO number series. Confirming it makes the real order and deletes the concept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_drafts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('source', 20);
            $table->string('title', 160)->default('');
            $table->jsonb('data');
            $table->timestampsTz();

            $table->index(['tenant_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_drafts');
    }
};
