<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Partial conversion of a quote into sales orders (TAK-0144): an order line remembers the quote line it came from and
 * the quantity of that quote line it covers (hundredths, as the quote counts), so the remainder stays open on the quote,
 * the same quantity is never converted twice and the final invoice of the quote leaves out what an order invoices. A
 * quote may now have several orders, so the "one order per quote" index becomes a plain index. The new columns are
 * expand only. Dropping the unique index is a contract step: the previous app version still refuses a second order of
 * a quote in code (`orderOf` before it converts), so only two conversions of one quote at the very same moment during
 * the rollout could both pass.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_order_lines', function (Blueprint $table) {
            // No foreign key: quote lines are replaced when a quote is saved; the order line keeps its own snapshot.
            $table->uuid('quote_line_id')->nullable();
            $table->integer('quote_hundredths')->nullable();
            $table->index(['tenant_id', 'quote_line_id']);
        });
        // contract: a quote can be converted in parts, into more than one order.
        DB::statement('DROP INDEX IF EXISTS web_orders_one_per_quote');
        DB::statement('CREATE INDEX IF NOT EXISTS web_orders_quote ON web_orders (tenant_id, quote_id) WHERE quote_id IS NOT NULL');
    }

    public function down(): void
    {
        // Once a quote has two orders the unique index cannot come back; the plain index then stays.
        $split = DB::selectOne('SELECT 1 AS found FROM web_orders WHERE quote_id IS NOT NULL GROUP BY tenant_id, quote_id HAVING COUNT(*) > 1 LIMIT 1');
        if ($split === null) {
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS web_orders_one_per_quote ON web_orders (tenant_id, quote_id) WHERE quote_id IS NOT NULL');
            DB::statement('DROP INDEX IF EXISTS web_orders_quote');
        }
        Schema::table('web_order_lines', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'quote_line_id']);
            $table->dropColumn(['quote_line_id', 'quote_hundredths']);
        });
    }
};
