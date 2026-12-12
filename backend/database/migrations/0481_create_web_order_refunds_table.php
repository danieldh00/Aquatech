<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Refunds of online paid webshop orders (ADR 0058). A refund is written first (aangevraagd) and only then sent to the
 * provider by a queue job; the provider's refund id and outcome come back on the same row. So a crash between the two
 * never loses or doubles a refund: the job finds an earlier refund at the provider by this row's id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_order_refunds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('web_order_id')->constrained('web_orders')->cascadeOnDelete();
            $table->foreignUuid('web_return_id')->nullable()->constrained('web_returns')->nullOnDelete();
            $table->string('provider_payment_id', 40);
            $table->string('provider_refund_id', 40)->nullable();
            $table->integer('amount_cents');
            $table->string('status', 20);
            $table->string('note', 200)->default('');
            $table->string('error', 200)->nullable();
            $table->smallInteger('attempts')->default(0);
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'web_order_id']);
            $table->index(['tenant_id', 'status', 'updated_at']);
        });
        DB::statement('ALTER TABLE web_order_refunds ADD CONSTRAINT web_order_refunds_amount_check CHECK (amount_cents > 0)');
        DB::statement("ALTER TABLE web_order_refunds ADD CONSTRAINT web_order_refunds_status_check CHECK (status IN ('aangevraagd', 'bezig', 'terugbetaald', 'mislukt'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('web_order_refunds');
    }
};
