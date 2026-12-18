<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleAlias;
use App\Domains\Articles\ArticlePackaging;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\Category;
use App\Domains\Articles\LegacyArticleImporter;
use App\Domains\Articles\Unit;
use App\Domains\Settings\Settings;
use App\Domains\Suppliers\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Taking over the catalogue of the old app: a copy of the tables the importer reads is made in a second schema.
 */
final class LegacyArticleImportTest extends TestCase
{
    use RefreshDatabase;

    private const string TENANT = '0193a1c2-0000-7000-8000-000000000001';

    private const string GROUP = '0193a1c2-0000-7000-8000-0000000000a1';

    private const string SUB = '0193a1c2-0000-7000-8000-0000000000a2';

    private const string SIMPLE = '0193a1c2-0000-7000-8000-0000000000a3';

    private const string SUPPLIER = '0193a1c2-0000-7000-8000-0000000000b1';

    protected function setUp(): void
    {
        parent::setUp();
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA legacy_hub;
            CREATE TABLE legacy_hub.tenants (id uuid, parent_id uuid, environment text, created_at timestamptz);
            CREATE TABLE legacy_hub.item_categories (id uuid, tenant_id uuid, parent_id uuid, name text, sort int, archived int, created_at timestamptz);
            CREATE TABLE legacy_hub.main_groups (id uuid, tenant_id uuid, code text, name text, sort int, archived int, created_at timestamptz);
            CREATE TABLE legacy_hub.sub_groups (id uuid, tenant_id uuid, main_group_id uuid, code text, name text, sort int, archived int, created_at timestamptz);
            CREATE TABLE legacy_hub.suppliers (id uuid, tenant_id uuid, name text, code text, contact_name text, email text, order_email text, phone text, website text, address text,
                postal_code text, city text, country text, language text, customer_no text, vat_no text, chamber_no text, iban text, payment_days int, min_order_amount double precision,
                franco_amount double precision, default_discount_pct double precision, notes text, archived int, created_at timestamptz,
                pickup_address text, bank text, bic text, creditor_no text, currency text, prepayment int, deposit_pct double precision, production_days int, transport_days int, incoterm text, discount_note text);
            CREATE TABLE legacy_hub.stock_items (id uuid, tenant_id uuid, code text, name text, unit text, ean text, description text, notes text, category_id uuid, main_group_id uuid,
                sub_group_id uuid, is_group int, group_id uuid, attributes text, sub_values text, vat_rate int, revenue_group text, cost_price double precision, transport_cost double precision,
                sale_price double precision, business_price double precision, price_mode text, price_factor double precision, weight_grams int, unit_content double precision,
                stock_managed int, specifications text, delivery_rules text, lead_days_min int, lead_days_max int, archived int, created_at timestamptz, updated_at timestamptz);
            CREATE TABLE legacy_hub.item_aliases (id uuid, tenant_id uuid, item_id uuid, alias text, kind text, created_at timestamptz);
            CREATE TABLE legacy_hub.item_suppliers (id uuid, tenant_id uuid, item_id uuid, supplier_id uuid, supplier_sku text, cost_price double precision, order_qty int,
                lead_days int, preferred int, rank int, created_at timestamptz);
            CREATE TABLE legacy_hub.item_packagings (id uuid, tenant_id uuid, item_id uuid, code text, name text, factor int, sale_price double precision, business_price double precision,
                ean text, audience text, active int, parent_id uuid, parent_qty int, created_at timestamptz);
            CREATE TABLE legacy_hub.item_images (id uuid, tenant_id uuid);
            CREATE TABLE legacy_hub.item_documents (id uuid, tenant_id uuid);
            SQL);
        $ids = [
            '{t}' => self::TENANT, '{g}' => self::GROUP, '{s}' => self::SUB, '{l}' => self::SIMPLE, '{b}' => self::SUPPLIER,
            '{c1}' => '0193a1c2-0000-7000-8000-0000000000c1', '{c2}' => '0193a1c2-0000-7000-8000-0000000000c2',
            '{d1}' => '0193a1c2-0000-7000-8000-0000000000d1', '{d2}' => '0193a1c2-0000-7000-8000-0000000000d2',
        ];
        // @phpstan-ignore argument.type (the statement is built from fixed test constants)
        DB::unprepared(strtr(<<<'SQL'
            INSERT INTO legacy_hub.tenants VALUES ('{t}', NULL, 'live', now());
            INSERT INTO legacy_hub.item_categories VALUES
                ('{c2}', '{t}', '{c1}', 'Sproeiers', 2, 0, now()),
                ('{c1}', '{t}', NULL, 'Beregening', 1, 0, now());
            INSERT INTO legacy_hub.main_groups VALUES ('{d1}', '{t}', 'UD', 'Uni Drip', 1, 0, now());
            INSERT INTO legacy_hub.sub_groups VALUES ('{d2}', '{t}', '{d1}', 'KBI', 'Koppeling', 1, 0, now());
            INSERT INTO legacy_hub.suppliers (id, tenant_id, name, code, country, language, min_order_amount, default_discount_pct, notes, archived, created_at,
                pickup_address, bank, bic, creditor_no, currency, prepayment, deposit_pct, production_days, transport_days, incoterm, discount_note)
                VALUES ('{b}', '{t}', 'Bosta', 'BO', 'Nederland', 'de', 250.5, 12.5, 'let op', 0, now(),
                'Industrieweg 1', 'ING', 'INGBNL2A', 'C-77', 'usd', 1, 30, 10, 21, 'FOB', '40% op alles');
            INSERT INTO legacy_hub.stock_items (id, tenant_id, code, name, unit, ean, is_group, group_id, attributes, sub_values, vat_rate, revenue_group, cost_price, sale_price, price_mode,
                category_id, main_group_id, sub_group_id, stock_managed, specifications, archived, created_at, updated_at) VALUES
                ('{s}', '{t}', 'UD.KBI.20', 'Koppeling 20', 'stuk', NULL, 0, '{g}', NULL, '{"Diameter":"20"}', 21, 'producten', 8.1, 14.95, 'vast',
                    '{c2}', NULL, NULL, 1, '[{"name":"Materiaal","value":"PE"}]', 0, now(), now()),
                ('{g}', '{t}', 'UD.KBI', 'Koppeling', 'stuk', NULL, 1, NULL, '[{"name":"Diameter","values":["20","25"]}]', NULL, 21, 'producten', NULL, NULL, 'vast',
                    '{c2}', '{d1}', '{d2}', 1, '[]', 0, now(), now()),
                ('{l}', '{t}', 'LOS.1', 'Los artikel', 'm', '8710000000000', 0, NULL, NULL, NULL, 9, 'diensten', 0.1, 0.3, 'factor',
                    NULL, NULL, NULL, 0, 'kapot', 1, now(), now());
            UPDATE legacy_hub.stock_items SET delivery_rules = '[{"method":"pallet","minQty":100,"maxQty":null},{"method":"drone","minQty":1}]', lead_days_min = 3, lead_days_max = 5 WHERE id = '{s}';
            UPDATE legacy_hub.stock_items SET lead_days_min = 4 WHERE id = '{l}';
            UPDATE legacy_hub.stock_items SET transport_cost = 0.35 WHERE id = '{s}';
            ALTER TABLE legacy_hub.stock_items ADD COLUMN supplier_delivers int NOT NULL DEFAULT 0;
            UPDATE legacy_hub.stock_items SET supplier_delivers = 1 WHERE id = '{s}';
            INSERT INTO legacy_hub.item_aliases VALUES
                (gen_random_uuid(), '{t}', '{l}', 'OUD-1', 'oud', now()),
                (gen_random_uuid(), '{t}', '{l}', 'UD.KBI', 'oud', now()),
                (gen_random_uuid(), '{t}', '{s}', 'OUD-1', 'oud', now());
            INSERT INTO legacy_hub.item_suppliers VALUES
                (gen_random_uuid(), '{t}', '{s}', '{b}', 'B-20', 8.1, 5, 3, 1, 1, now()),
                (gen_random_uuid(), '{t}', '{s}', '{b}', 'B-DUBBEL', 8.1, 5, 3, 1, 2, now());
            INSERT INTO legacy_hub.item_packagings VALUES
                (gen_random_uuid(), '{t}', '{s}', 'DOOS', 'Doos van 10', 10, 120.0, NULL, NULL, 'iedereen', 1, NULL, NULL, now()),
                (gen_random_uuid(), '{t}', '{s}', 'ATN.PF230V13A-D12', 'Doos van 12', 12, 130.0, NULL, NULL, 'iedereen', 1, NULL, NULL, now()),
                (gen_random_uuid(), '{t}', '{s}', 'KLEIN', 'Te klein', 1, NULL, NULL, NULL, 'iedereen', 1, NULL, NULL, now());
            INSERT INTO legacy_hub.item_images VALUES (gen_random_uuid(), '{t}');
            INSERT INTO legacy_hub.item_documents VALUES (gen_random_uuid(), '{t}'), (gen_random_uuid(), '{t}');
            SQL, $ids));
    }

    public function test_the_catalogue_is_copied_with_ids_cents_and_rules_kept(): void
    {
        $counts = app(LegacyArticleImporter::class)->run(DB::connection(), 'legacy_hub');

        $this->assertSame(3, $counts['articles']);
        $group = Article::query()->findOrFail(self::GROUP);
        $this->assertTrue($group->is_group);
        $this->assertSame([['name' => 'Diameter', 'values' => ['20', '25']]], $group->options);
        $sub = Article::query()->findOrFail(self::SUB);
        $this->assertSame(self::GROUP, $sub->group_id);
        $this->assertSame(810, $sub->cost_price_cents);
        $this->assertSame(35, $sub->transport_cost_cents);
        $this->assertTrue($sub->supplier_delivers);
        $this->assertFalse($group->supplier_delivers);
        $this->assertSame(1495, $sub->sale_price_cents);
        $this->assertSame([['name' => 'Materiaal', 'value' => 'PE']], $sub->specifications);
        $this->assertSame(['Diameter' => '20'], $sub->sub_values);
        // Delivery terms (ADR 0093): minQty/maxQty become min_qty/max_qty, an unknown method is left out, a lead time only as a pair.
        $this->assertEquals([['method' => 'pallet', 'min_qty' => 100, 'max_qty' => null]], $sub->delivery_rules);
        $this->assertSame([3, 5], [$sub->lead_days_min, $sub->lead_days_max]);
        $simple = Article::query()->findOrFail(self::SIMPLE);
        $this->assertSame(10, $simple->cost_price_cents);
        $this->assertSame(30, $simple->sale_price_cents);
        $this->assertSame('factor', $simple->price_mode);
        $this->assertNotNull($simple->archived_at);
        $this->assertFalse($simple->stock_managed);
        $this->assertSame([], $simple->specifications);
        $this->assertSame([null, null], [$simple->lead_days_min, $simple->lead_days_max]);
        $this->assertSame(Category::query()->where('name', 'Sproeiers')->value('id'), $group->category_id);
        $this->assertSame(2, Category::query()->where('name', 'Sproeiers')->value('level'));
        $this->assertSame(1, Supplier::query()->count());
        $this->assertSame(25050, Supplier::query()->value('min_order_amount_cents'));
        $supplier = Supplier::query()->firstOrFail();
        $this->assertSame(['Industrieweg 1', 'ING', 'INGBNL2A', 'C-77', 'USD', true, '30.00', 10, 21, 'FOB', '40% op alles'], [
            $supplier->pickup_address, $supplier->bank, $supplier->bic, $supplier->creditor_no, $supplier->currency, $supplier->prepayment,
            $supplier->deposit_pct, $supplier->production_days, $supplier->transport_days, $supplier->incoterm, $supplier->discount_note,
        ]);
        $this->assertSame('de', Supplier::query()->value('language'));
        $this->assertSame(1, $counts['brands']);
        $this->assertSame(1, $counts['kinds']);
        $this->assertContains('stuk', Unit::query()->pluck('name')->all());
    }

    public function test_doubles_are_left_out_and_counted(): void
    {
        $counts = app(LegacyArticleImporter::class)->run(DB::connection(), 'legacy_hub');

        // OUD-1 once, the alias equal to an article code is refused, the same alias on a second article too.
        $this->assertSame(1, ArticleAlias::query()->count());
        $this->assertSame(2, $counts['aliases_dropped']);
        // One preferred link, the second row for the same article and supplier is dropped.
        $this->assertSame(1, ArticleSupplier::query()->count());
        $this->assertTrue((bool) ArticleSupplier::query()->value('preferred'));
        $this->assertSame(1, $counts['supplier_links_dropped']);
        // A packaging needs a factor of 2 or more.
        $this->assertSame(2, ArticlePackaging::query()->count());
        $this->assertSame(1, $counts['packagings_dropped']);
        // A code longer than 10 characters (migration 0168) is kept whole, not cut off.
        $this->assertTrue(ArticlePackaging::query()->where('code', 'ATN.PF230V13A-D12')->exists());
        // Pictures and PDFs are only counted.
        $this->assertSame(1, $counts['images_skipped']);
        $this->assertSame(2, $counts['documents_skipped']);
    }

    public function test_running_it_again_changes_nothing_and_a_dry_run_writes_nothing(): void
    {
        $importer = app(LegacyArticleImporter::class);
        $importer->run(DB::connection(), 'legacy_hub', true);
        $this->assertSame(0, Article::query()->count());

        $importer->run(DB::connection(), 'legacy_hub');
        $again = $importer->run(DB::connection(), 'legacy_hub');

        $this->assertSame(3, Article::query()->count());
        $this->assertSame(0, $again['articles']);
        $this->assertSame(3, $again['articles_existing']);
        $this->assertSame(1, ArticleAlias::query()->count());
        $this->assertSame(1, Supplier::query()->count());
    }

    public function test_the_command_reports_and_needs_a_connection(): void
    {
        config(['database.connections.legacy' => null]);
        $this->assertSame(1, Artisan::call('artikelen:import-oud'));
        $this->assertStringContainsString('Geef --url', Artisan::output());

        $this->assertSame(1, Artisan::call('artikelen:import-oud', ['--url' => 'postgres://nobody:none@127.0.0.1:1/none']));
        $this->assertStringContainsString('Overnemen mislukt', Artisan::output());
    }

    public function test_auto_takes_the_old_schema_over_once_and_remembers_it(): void
    {
        config(['database.legacy_schema' => 'legacy_hub']);

        $this->assertSame(0, Artisan::call('artikelen:import-oud', ['--auto' => true]));
        $this->assertTrue((new Settings)->isStored('articlesImport'));
        $this->assertSame(3, Article::query()->count());
        $this->assertIsInt((new Settings)->array('articlesImport')['articles'] ?? null);

        Article::query()->where('code', 'LOS.1')->delete();
        $this->assertSame(0, Artisan::call('artikelen:import-oud', ['--auto' => true]));
        $this->assertSame(2, Article::query()->count(), 'second start does nothing');
    }

    public function test_auto_takes_dropped_packagings_again_once(): void
    {
        config(['database.legacy_schema' => 'legacy_hub']);
        Artisan::call('artikelen:import-oud', ['--auto' => true]);
        $this->assertSame(2, ArticlePackaging::query()->count());

        // Simulates the first import that dropped packagings: they are missing here now.
        ArticlePackaging::query()->delete();
        Artisan::call('artikelen:import-oud', ['--auto' => true]);
        $this->assertSame(2, ArticlePackaging::query()->count(), 'retried at the next start');
        $this->assertArrayHasKey('packagings_retried_at', (new Settings)->array('articlesImport'));

        ArticlePackaging::query()->delete();
        Artisan::call('artikelen:import-oud', ['--auto' => true]);
        $this->assertSame(0, ArticlePackaging::query()->count(), 'only once');
    }

    public function test_own_units_come_along_also_when_no_article_uses_them(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE legacy_hub.stock_units (id uuid, tenant_id uuid, name text, created_at timestamptz);
            INSERT INTO legacy_hub.stock_units VALUES (gen_random_uuid(), '0193a1c2-0000-7000-8000-000000000001', 'big bag', now()),
                (gen_random_uuid(), '0193a1c2-0000-7000-8000-000000000001', 'M', now());
            SQL);
        config(['database.legacy_schema' => 'legacy_hub']);
        Artisan::call('artikelen:import-oud', ['--auto' => true]);
        $this->assertTrue(Unit::query()->where('name', 'big bag')->exists());
        // A unit that exists here with another case is not added twice.
        $this->assertSame(1, Unit::query()->whereRaw('lower(name) = ?', ['m'])->count());

        // As the first import on live left it: the own unit is missing, the retry adds it once.
        Unit::query()->where('name', 'big bag')->delete();
        Artisan::call('artikelen:import-oud', ['--auto' => true]);
        $this->assertTrue(Unit::query()->where('name', 'big bag')->exists());
        $this->assertArrayHasKey('units_retried_at', (new Settings)->array('articlesImport'));

        Unit::query()->where('name', 'big bag')->delete();
        Artisan::call('artikelen:import-oud', ['--auto' => true]);
        $this->assertFalse(Unit::query()->where('name', 'big bag')->exists(), 'only once');
    }

    public function test_a_bad_schema_name_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(LegacyArticleImporter::class)->run(DB::connection(), 'legacy; drop table users');
    }
}
