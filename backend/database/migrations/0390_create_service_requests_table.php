<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Meldingen (ADR 0100): a customer reports a fault, asks for maintenance or asks something in the portal, with up to
 * six photos. Staff answer, set the status or make a work order of it. Number `M-<year>-0001` per organisation.
 * `installation_id` is the work order the report is about (design and zones go along to the new work order).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('number', 20);
            $table->foreignUuid('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('customer_name', 200)->default('');
            $table->string('kind', 12)->default('storing');
            $table->boolean('urgent')->default(false);
            $table->string('subject', 200);
            $table->text('description')->default('');
            $table->string('address', 400)->default('');
            $table->string('phone', 40)->default('');
            $table->string('email', 200)->default('');
            $table->string('preferred', 300)->default('');
            $table->foreignUuid('installation_id')->nullable()->constrained('work_orders')->nullOnDelete();
            $table->string('status', 16)->default('nieuw');
            $table->text('reply')->default('');
            $table->text('note')->default('');
            $table->foreignUuid('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('handled_by_name', 200)->default('');
            $table->foreignUuid('work_order_id')->nullable()->constrained('work_orders')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->index(['tenant_id', 'customer_id', 'created_at']);
            $table->index(['tenant_id', 'work_order_id']);
        });
        DB::statement("ALTER TABLE service_requests ADD CONSTRAINT service_requests_values_check CHECK (kind IN ('storing', 'onderhoud', 'overig') AND status IN ('nieuw', 'in_behandeling', 'ingepland', 'afgehandeld', 'afgewezen', 'ingetrokken'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('service_requests');
    }
};
