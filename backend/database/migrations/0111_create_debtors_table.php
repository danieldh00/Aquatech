<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Debtors (domain Klanten, ADR 0022): the customers of the invoices, with a number of their own per organisation as
 * in the bookkeeping. A debtor is recognised by its customer, its webshop customer or match_key (e-mail, else name).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('debtors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->integer('number');
            $table->string('name', 200);
            $table->string('contact', 200)->nullable();
            $table->text('address')->nullable();
            $table->string('email', 200)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('vat_number', 30)->nullable();
            // 'e:<e-mail>' or 'n:<name>' in lower case: how a debtor is found again without a customer.
            $table->string('match_key', 210)->nullable();
            $table->foreignUuid('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('shop_customer_id', 64)->nullable();
            $table->string('source', 20)->default('factuur');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'match_key']);
            $table->index(['tenant_id', 'shop_customer_id']);
        });

        DB::statement("alter table debtors add constraint debtors_source_check check (source in ('factuur', 'webshop', 'handmatig'))");
        // A customer has at most one debtor.
        DB::statement('create unique index debtors_tenant_customer_unique on debtors (tenant_id, customer_id) where customer_id is not null');
    }

    public function down(): void
    {
        Schema::dropIfExists('debtors');
    }
};
