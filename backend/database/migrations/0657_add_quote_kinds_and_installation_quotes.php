<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quotes of the kind Handel or Installatie (ADR 0172, Melding: TAK-0360, TAK-0361, TAK-0362, TAK-0364, TAK-0365,
 * TAK-0366):
 * - quotes.kind and customers.quote_kind (the default for a new quote);
 * - quotes.installation: hourly rate, labour correction, travel, crew and the parts that are not placed yet;
 * - quote_lines.installation: what is behind an installation post (articles, hours, machine costs) or the installation
 *   time of a material line; quote_lines.base_unit_price_cents is the price before the share of the travel costs;
 *   quote_lines.price_manual marks a price typed by hand, which a recalculation leaves alone;
 * - the installation time per unit of an article or category, in hundredths of a minute.
 * Existing quotes become Installatie when they have labour, other lines, a plan or a work order, otherwise Handel; their
 * prices count as typed by hand. Only adds, so the previous version still runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->string('kind', 12)->default('handel');
            $table->jsonb('installation')->nullable();
            $table->index(['tenant_id', 'kind']);
        });
        DB::statement("ALTER TABLE quotes ADD CONSTRAINT quotes_kind_check CHECK (kind IN ('handel', 'installatie'))");

        Schema::table('quote_lines', function (Blueprint $table) {
            $table->jsonb('installation')->nullable();
            $table->bigInteger('base_unit_price_cents')->nullable();
            $table->boolean('price_manual')->default(true);
        });
        // contract: only widens the check; the previous version never writes the new value.
        DB::statement('ALTER TABLE quote_lines DROP CONSTRAINT quote_lines_section_check');
        DB::statement("ALTER TABLE quote_lines ADD CONSTRAINT quote_lines_section_check CHECK (section IN ('materiaal', 'arbeid', 'post', 'overig'))");

        Schema::table('customers', function (Blueprint $table) {
            $table->string('quote_kind', 12)->default('handel');
        });
        DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_quote_kind_check CHECK (quote_kind IN ('handel', 'installatie'))");

        foreach (['articles', 'item_categories'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->integer('install_minutes_hundredths')->nullable();
            });
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_install_minutes_check CHECK (install_minutes_hundredths BETWEEN 0 AND 6000000)");
        }

        DB::statement(<<<'SQL'
            UPDATE quotes SET kind = 'installatie'
            WHERE plan_id IS NOT NULL
               OR EXISTS (SELECT 1 FROM quote_lines l WHERE l.quote_id = quotes.id AND l.code IS DISTINCT FROM 'VERZENDKOSTEN' AND (l.section <> 'materiaal' OR l.article_id IS NULL))
               OR EXISTS (SELECT 1 FROM work_orders w WHERE w.quote_id = quotes.id AND w.deleted_at IS NULL)
            SQL);
    }

    public function down(): void
    {
        foreach (['item_categories', 'articles'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('install_minutes_hundredths');
            });
        }
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('quote_kind');
        });
        DB::statement("UPDATE quote_lines SET section = 'overig' WHERE section = 'post'");
        DB::statement('ALTER TABLE quote_lines DROP CONSTRAINT quote_lines_section_check');
        DB::statement("ALTER TABLE quote_lines ADD CONSTRAINT quote_lines_section_check CHECK (section IN ('materiaal', 'arbeid', 'overig'))");
        Schema::table('quote_lines', function (Blueprint $table) {
            $table->dropColumn(['installation', 'base_unit_price_cents', 'price_manual']);
        });
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'kind']);
            $table->dropColumn(['kind', 'installation']);
        });
    }
};
