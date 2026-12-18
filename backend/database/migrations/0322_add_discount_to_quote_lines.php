<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A quote line gets its own discount (Melding: TAK-0079): a percentage in basis points or a fixed amount in cents off the
 * unit price excl. VAT. The unit price stays the gross price; amount_cents becomes quantity x net price. Only adds, with
 * defaults of "no discount", so the previous version still reads and writes the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_lines', function (Blueprint $table) {
            $table->string('discount_type', 6)->default('pct');
            $table->integer('discount_bp')->default(0);
            $table->bigInteger('discount_cents')->default(0);
        });
        DB::statement("ALTER TABLE quote_lines ADD CONSTRAINT quote_lines_discount_check CHECK (discount_type IN ('pct', 'amount') AND discount_bp BETWEEN 0 AND 10000 AND discount_cents >= 0)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE quote_lines DROP CONSTRAINT quote_lines_discount_check');
        Schema::table('quote_lines', function (Blueprint $table) {
            $table->dropColumn(['discount_type', 'discount_bp', 'discount_cents']);
        });
    }
};
