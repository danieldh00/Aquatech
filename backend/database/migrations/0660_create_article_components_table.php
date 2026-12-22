<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Composed products (ADR 0174, Melding: TAK-0373):
 * - article_components: the articles a composed product is made of, with the quantity per piece in the base unit of the
 *   component. An article with rows here is a composed product; there is no separate flag;
 * - articles.composition_fixed_cents: the fixed amount on top of the parts (prefab) in price mode `onderdelen`;
 * - price mode `onderdelen` and the movement kind `samenstellen`;
 * - triggers that keep the cost price (always) and the sale price (price mode `onderdelen`) of a composed product equal
 *   to the sum of its parts. In the database, because article prices are written in many places (form, bulk, import,
 *   price list, receipt, proposal) and none of them may forget it. Per part the amount is rounded to cents, so the sum
 *   is the sum of the lines on the screen; one part without a price makes the total unknown, never a guess.
 * Only adds, so the previous version still runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_components', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignUuid('component_id')->constrained('articles')->restrictOnDelete();
            $table->decimal('quantity', 14, 4);
            $table->integer('sort')->default(0);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'article_id', 'component_id']);
            $table->index(['tenant_id', 'component_id']);
        });
        DB::statement('ALTER TABLE article_components ADD CONSTRAINT article_components_values_check CHECK (quantity > 0 AND article_id <> component_id)');
        DB::statement('ALTER TABLE article_components ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON article_components USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");

        Schema::table('articles', function (Blueprint $table) {
            $table->bigInteger('composition_fixed_cents')->default(0);
        });
        DB::statement('ALTER TABLE articles ADD CONSTRAINT articles_composition_fixed_check CHECK (composition_fixed_cents >= 0)');
        // contract: only widens the checks; the previous version never writes the new values.
        DB::statement('ALTER TABLE articles DROP CONSTRAINT articles_price_mode_check');
        DB::statement("ALTER TABLE articles ADD CONSTRAINT articles_price_mode_check CHECK (price_mode IN ('vast', 'factor', 'onderdelen'))");
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT stock_movements_kind_check');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_kind_check CHECK (kind IN ('ontvangst', 'afboeking', 'retour', 'correctie', 'telling', 'samenstellen'))");

        // The lock comes first and in its own statement: the sum after it then sees what another transaction just committed.
        DB::statement(<<<'SQL'
            CREATE FUNCTION composed_articles_sync(composed uuid[]) RETURNS void LANGUAGE plpgsql AS $$
            BEGIN
                PERFORM 1 FROM articles WHERE id = ANY(composed) ORDER BY id FOR UPDATE;
                UPDATE articles c
                SET cost_price_cents = parts.cost,
                    transport_cost_cents = NULL,
                    sale_price_cents = CASE WHEN c.price_mode = 'onderdelen' THEN parts.sale + c.composition_fixed_cents ELSE c.sale_price_cents END,
                    updated_at = now()
                FROM (
                    SELECT ac.article_id,
                           CASE WHEN bool_or(p.cost_price_cents IS NULL) THEN NULL
                                ELSE sum(round((p.cost_price_cents + greatest(0, coalesce(p.transport_cost_cents, 0))) * ac.quantity)) END::bigint AS cost,
                           CASE WHEN bool_or(p.sale_price_cents IS NULL) THEN NULL
                                ELSE sum(round(p.sale_price_cents * ac.quantity)) END::bigint AS sale
                    FROM article_components ac
                    JOIN articles p ON p.id = ac.component_id
                    WHERE ac.article_id = ANY(composed)
                    GROUP BY ac.article_id
                ) parts
                WHERE c.id = parts.article_id
                  AND (c.cost_price_cents IS DISTINCT FROM parts.cost
                       OR c.transport_cost_cents IS NOT NULL
                       OR (c.price_mode = 'onderdelen' AND c.sale_price_cents IS DISTINCT FROM parts.sale + c.composition_fixed_cents));
            END $$
            SQL);

        DB::statement(<<<'SQL'
            CREATE FUNCTION articles_price_changed() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                composed uuid[];
            BEGIN
                SELECT array_agg(DISTINCT article_id) INTO composed FROM article_components WHERE article_id = NEW.id OR component_id = NEW.id;
                IF composed IS NOT NULL THEN
                    PERFORM composed_articles_sync(composed);
                END IF;
                RETURN NULL;
            END $$
            SQL);
        DB::statement(<<<'SQL'
            CREATE TRIGGER articles_price_changed AFTER UPDATE ON articles FOR EACH ROW
            WHEN (OLD.cost_price_cents IS DISTINCT FROM NEW.cost_price_cents
               OR OLD.transport_cost_cents IS DISTINCT FROM NEW.transport_cost_cents
               OR OLD.sale_price_cents IS DISTINCT FROM NEW.sale_price_cents
               OR OLD.price_mode IS DISTINCT FROM NEW.price_mode
               OR OLD.composition_fixed_cents IS DISTINCT FROM NEW.composition_fixed_cents)
            EXECUTE FUNCTION articles_price_changed()
            SQL);

        DB::statement(<<<'SQL'
            CREATE FUNCTION article_components_changed() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                PERFORM composed_articles_sync(ARRAY[CASE WHEN TG_OP = 'DELETE' THEN OLD.article_id ELSE NEW.article_id END]);
                RETURN NULL;
            END $$
            SQL);
        DB::statement('CREATE TRIGGER article_components_changed AFTER INSERT OR UPDATE OR DELETE ON article_components FOR EACH ROW EXECUTE FUNCTION article_components_changed()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS articles_price_changed ON articles');
        Schema::dropIfExists('article_components');
        DB::statement('DROP FUNCTION IF EXISTS article_components_changed()');
        DB::statement('DROP FUNCTION IF EXISTS articles_price_changed()');
        DB::statement('DROP FUNCTION IF EXISTS composed_articles_sync(uuid[])');

        DB::statement("UPDATE stock_movements SET kind = 'correctie' WHERE kind = 'samenstellen'");
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT stock_movements_kind_check');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_kind_check CHECK (kind IN ('ontvangst', 'afboeking', 'retour', 'correctie', 'telling'))");

        DB::statement("UPDATE articles SET price_mode = 'vast' WHERE price_mode = 'onderdelen'");
        DB::statement('ALTER TABLE articles DROP CONSTRAINT articles_price_mode_check');
        DB::statement("ALTER TABLE articles ADD CONSTRAINT articles_price_mode_check CHECK (price_mode IN ('vast', 'factor'))");
        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn('composition_fixed_cents');
        });
    }
};
