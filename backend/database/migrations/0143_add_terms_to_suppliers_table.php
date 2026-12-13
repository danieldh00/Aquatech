<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The financial and delivery terms of a supplier that the old app had: pickup address, bank, BIC, creditor number,
 * currency, prepayment, deposit, production and transport days, incoterm and the note on the discount. Only adds, so
 * the previous version still reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('pickup_address', 300)->default('');
            $table->string('bank', 100)->default('');
            $table->string('bic', 20)->default('');
            $table->string('creditor_no', 40)->default('');
            $table->string('currency', 3)->default('EUR');
            $table->boolean('prepayment')->default(false);
            $table->decimal('deposit_pct', 5, 2)->nullable();
            $table->integer('production_days')->nullable();
            $table->integer('transport_days')->nullable();
            $table->string('incoterm', 3)->default('');
            $table->string('discount_note', 500)->default('');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn(['pickup_address', 'bank', 'bic', 'creditor_no', 'currency', 'prepayment', 'deposit_pct', 'production_days', 'transport_days', 'incoterm', 'discount_note']);
        });
    }
};
