<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Returns of webshop orders (ADR 0057). The customer asks within 14 days after the last shipment which shipped pieces
 * come back and why; staff approve (all or part) or refuse, and complete the return when the goods are in. The lines
 * point at the order lines: name, unit and price come from there, never from the request.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_returns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('web_order_id')->constrained('web_orders')->cascadeOnDelete();
            $table->string('number', 40);
            $table->string('status', 20);
            $table->string('reason', 20);
            $table->text('note')->default('');
            $table->text('decision_note')->default('');
            $table->boolean('restocked')->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->index(['tenant_id', 'web_order_id']);
        });
        DB::statement("ALTER TABLE web_returns ADD CONSTRAINT web_returns_status_check CHECK (status IN ('aangevraagd', 'goedgekeurd', 'afgewezen', 'ingetrokken', 'afgerond'))");

        Schema::create('web_return_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('web_return_id')->constrained('web_returns')->cascadeOnDelete();
            $table->foreignUuid('web_order_line_id')->constrained('web_order_lines')->cascadeOnDelete();
            $table->integer('requested_qty');
            $table->integer('qty');

            $table->unique(['web_return_id', 'web_order_line_id']);
            $table->index(['tenant_id', 'web_order_line_id']);
        });
        DB::statement('ALTER TABLE web_return_lines ADD CONSTRAINT web_return_lines_qty_check CHECK (requested_qty > 0 AND qty >= 0 AND qty <= requested_qty)');
    }

    public function down(): void
    {
        Schema::dropIfExists('web_return_lines');
        Schema::dropIfExists('web_returns');
    }
};
