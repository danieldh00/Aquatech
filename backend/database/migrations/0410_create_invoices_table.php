<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Invoices (domain Invoices, ADR 0050). A draft has no number; finalising gives the next number of its prefix and
 * year without gaps and locks the invoice. Money in whole cents; the totals and the VAT per rate are stored when the
 * invoice is saved, so a final invoice is never recalculated. The customer is a snapshot (name, address, VAT number).
 *
 * Links to quotes, work orders and webshop orders are plain uuid columns: those tables live in other (later) blocks,
 * their foreign keys follow there (ADR 0050).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('number', 40)->nullable();
            $table->string('number_prefix', 12)->nullable();
            $table->smallInteger('number_year')->nullable();
            $table->integer('number_sequence')->nullable();
            $table->string('status', 20)->default('concept');
            $table->string('kind', 20)->default('factuur');
            $table->uuid('credit_of_id')->nullable();
            $table->foreignUuid('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignUuid('debtor_id')->nullable()->constrained('debtors')->nullOnDelete();
            $table->uuid('web_order_id')->nullable();
            $table->uuid('quote_id')->nullable();
            $table->uuid('work_order_id')->nullable();
            $table->string('source', 20)->default('handmatig');
            $table->date('invoice_date');
            $table->date('due_date');
            $table->smallInteger('payment_days')->nullable();
            $table->string('language', 2)->default('nl');
            $table->string('reference', 120)->nullable();
            $table->jsonb('customer');
            $table->string('customer_name', 200)->default('');
            $table->text('intro')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('prices_incl')->default(false);
            $table->boolean('vat_reverse_charge')->default(false);
            $table->string('discount_type', 10)->default('pct');
            $table->integer('discount_bp')->default(0);
            $table->bigInteger('discount_cents')->default(0);
            $table->string('discount_note', 120)->nullable();
            $table->bigInteger('subtotal_cents')->default(0);
            $table->bigInteger('discount_total_cents')->default(0);
            $table->bigInteger('excl_cents')->default(0);
            $table->bigInteger('vat_cents')->default(0);
            $table->bigInteger('total_cents')->default(0);
            $table->jsonb('vat_breakdown');
            $table->jsonb('deposit')->nullable();
            $table->boolean('stock_booked')->default(false);
            $table->string('paid_via', 20)->nullable();
            $table->timestampTz('finalized_at')->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('credited_at')->nullable();
            $table->timestampTz('exported_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->string('sent_to', 254)->nullable();
            $table->string('send_error', 500)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'number']);
            $table->unique(['tenant_id', 'number_prefix', 'number_year', 'number_sequence']);
            $table->index(['tenant_id', 'invoice_date']);
            $table->index(['tenant_id', 'status', 'due_date']);
            $table->index(['tenant_id', 'customer_id', 'invoice_date']);
            $table->index(['tenant_id', 'debtor_id']);
            $table->index(['tenant_id', 'credit_of_id']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreign('credit_of_id')->references('id')->on('invoices')->nullOnDelete();
        });

        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_status_check CHECK (status IN ('concept', 'definitief', 'betaald'))");
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_kind_check CHECK (kind IN ('factuur', 'credit'))");
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_source_check CHECK (source IN ('handmatig', 'webshop', 'offerte', 'werkorder', 'import'))");
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_discount_check CHECK (discount_type IN ('pct', 'amount') AND discount_bp BETWEEN 0 AND 10000 AND discount_cents >= 0)");
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_language_check CHECK (language IN ('nl', 'en'))");
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_paid_via_check CHECK (paid_via IS NULL OR paid_via IN ('handmatig', 'online', 'webshop'))");
        // A final invoice always has its number; a draft never.
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_number_check CHECK ((status = 'concept') = (number IS NULL))");
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_customer_object CHECK (jsonb_typeof(customer) = 'object')");
        // One invoice per webshop order, and one deposit invoice per quote that is not credited.
        DB::statement('CREATE UNIQUE INDEX invoices_web_order_once ON invoices (tenant_id, web_order_id) WHERE web_order_id IS NOT NULL AND kind = \'factuur\'');
        DB::statement('CREATE UNIQUE INDEX invoices_deposit_once ON invoices (tenant_id, quote_id) WHERE deposit IS NOT NULL AND kind = \'factuur\' AND credited_at IS NULL');

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->smallInteger('position');
            $table->foreignUuid('article_id')->nullable()->constrained('articles')->nullOnDelete();
            $table->string('code', 40)->nullable();
            $table->string('description', 500);
            // Quantity in hundredths (1,25 uur = 125), price per unit in cents (incl. VAT when the invoice has prices_incl).
            $table->integer('quantity_hundredths');
            $table->string('unit', 12)->nullable();
            $table->bigInteger('unit_price_cents');
            $table->bigInteger('amount_cents');
            $table->smallInteger('vat_rate');
            $table->string('revenue_group', 20)->default('producten');
            $table->boolean('is_deposit')->default(false);

            $table->index(['tenant_id', 'invoice_id', 'position']);
            $table->index(['tenant_id', 'code']);
        });

        DB::statement('ALTER TABLE invoice_lines ADD CONSTRAINT invoice_lines_vat_check CHECK (vat_rate IN (0, 9, 21))');
        DB::statement("ALTER TABLE invoice_lines ADD CONSTRAINT invoice_lines_group_check CHECK (revenue_group IN ('producten', 'arbeid', 'overig'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
    }
};
