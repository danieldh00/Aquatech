<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Articles\Category;
use App\Domains\Settings\Legacy\ParkedSettings;
use App\Domains\Settings\Settings;
use App\Domains\Stock\Freight\FreightInvoice;
use App\Domains\Stock\Freight\FreightInvoiceLayer;
use App\Domains\Stock\Freight\FreightRule;
use App\Domains\Stock\Freight\FreightSetup;
use App\Domains\Stock\StockLayer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/** voorraad:import-oud takes the freight of the old app over (ADR 0120): setting, rules, freight per layer and invoices. */
final class LegacyFreightImportTest extends TestCase
{
    use RefreshDatabase;
    use StockTestHelpers;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f001';

    private const string LAYER = '0193a1c2-7d4e-7f00-8a00-00000000c001';

    private const string MOVEMENT = '0193a1c2-7d4e-7f00-8a00-00000000d001';

    private const string INVOICE = '0193a1c2-7d4e-7f00-8a00-00000000e001';

    private string $coupling = '';

    private string $category = '';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.legacy_schema' => 'oude_vracht_test']);
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA oude_vracht_test;
            CREATE TABLE oude_vracht_test.tenants (id uuid PRIMARY KEY, slug text, environment text, parent_id uuid, created_at timestamptz);
            CREATE TABLE oude_vracht_test.stock_items (id uuid, tenant_id uuid, is_group bigint, on_hand numeric, min_qty numeric, reorder_qty numeric, location text,
                created_at timestamptz, updated_at timestamptz, freight_mode text, freight_pct numeric, freight_per_qty numeric, freight_unit text);
            CREATE TABLE oude_vracht_test.item_categories (id uuid, tenant_id uuid, freight_mode text, freight_pct numeric, freight_per_qty numeric, freight_unit text);
            CREATE TABLE oude_vracht_test.stock_layers (id uuid, tenant_id uuid, item_id uuid, movement_id uuid, received_at timestamptz, qty numeric, remaining numeric,
                unit_cost numeric, source text, created_at timestamptz, freight_amount numeric, freight_source text);
            CREATE TABLE oude_vracht_test.stock_movements (id uuid, tenant_id uuid, item_id uuid, kind text, qty numeric, balance numeric, work_order_id uuid, source text, note text, user_id uuid, user_name text, created_at timestamptz);
            CREATE TABLE oude_vracht_test.stock_reservations (tenant_id uuid, item_id uuid, work_order_id uuid, web_order_id uuid, qty numeric, updated_at timestamptz);
            CREATE TABLE oude_vracht_test.freight_invoices (id uuid, tenant_id uuid, invoice_number text, carrier text, invoice_date text, amount numeric, note text, created_by text, created_at timestamptz);
            CREATE TABLE oude_vracht_test.freight_invoice_layers (id uuid, tenant_id uuid, invoice_id uuid, layer_id uuid, item_id uuid, amount numeric, created_at timestamptz);
            SQL);
        DB::table('oude_vracht_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);
        $category = new Category;
        $category->forceFill(['name' => 'Beregening', 'level' => 1])->save();
        $this->category = $category->id;
        $this->coupling = $this->article('KBI.20.12', 150)->id;
        DB::table('oude_vracht_test.stock_items')->insert([
            'id' => $this->coupling, 'tenant_id' => self::OLD_TENANT, 'is_group' => 0, 'on_hand' => 8, 'min_qty' => 0, 'reorder_qty' => null, 'location' => '',
            'created_at' => '2026-10-01T09:00:00Z', 'updated_at' => '2026-10-01T09:00:00Z', 'freight_mode' => 'per_eenheid', 'freight_pct' => null, 'freight_per_qty' => 120, 'freight_unit' => 'europallet',
        ]);
        DB::table('oude_vracht_test.item_categories')->insert(['id' => $this->category, 'tenant_id' => self::OLD_TENANT, 'freight_mode' => 'percentage', 'freight_pct' => 4.5, 'freight_per_qty' => null, 'freight_unit' => '']);
        DB::table('oude_vracht_test.stock_movements')->insert([
            'id' => self::MOVEMENT, 'tenant_id' => self::OLD_TENANT, 'item_id' => $this->coupling, 'kind' => 'ontvangst', 'qty' => 10, 'balance' => 10,
            'work_order_id' => null, 'source' => 'inkoop:IO2026-0001', 'note' => '', 'user_id' => null, 'user_name' => 'Daan', 'created_at' => '2026-11-01T09:00:00Z',
        ]);
        DB::table('oude_vracht_test.stock_layers')->insert([
            'id' => self::LAYER, 'tenant_id' => self::OLD_TENANT, 'item_id' => $this->coupling, 'movement_id' => self::MOVEMENT, 'received_at' => '2026-11-01T09:00:00Z',
            'qty' => 10, 'remaining' => 8, 'unit_cost' => 1.2, 'source' => 'ontvangst', 'created_at' => '2026-11-01T09:00:00Z', 'freight_amount' => 12.34, 'freight_source' => 'factuur',
        ]);
        DB::table('oude_vracht_test.freight_invoices')->insert([
            ['id' => self::INVOICE, 'tenant_id' => self::OLD_TENANT, 'invoice_number' => 'V-1', 'carrier' => 'Vervoer', 'invoice_date' => '2026-11-03', 'amount' => 12.34, 'note' => '', 'created_by' => 'Daan', 'created_at' => '2026-11-03T09:00:00Z'],
            ['id' => '0193a1c2-7d4e-7f00-8a00-00000000e002', 'tenant_id' => self::OLD_TENANT, 'invoice_number' => '', 'carrier' => '', 'invoice_date' => '2026-11-03', 'amount' => 1, 'note' => '', 'created_by' => '', 'created_at' => '2026-11-03T09:00:00Z'],
        ]);
        DB::table('oude_vracht_test.freight_invoice_layers')->insert([
            ['id' => '0193a1c2-7d4e-7f00-8a00-00000000e101', 'tenant_id' => self::OLD_TENANT, 'invoice_id' => self::INVOICE, 'layer_id' => self::LAYER, 'item_id' => $this->coupling, 'amount' => 12.34, 'created_at' => '2026-11-03T09:00:00Z'],
            ['id' => '0193a1c2-7d4e-7f00-8a00-00000000e102', 'tenant_id' => self::OLD_TENANT, 'invoice_id' => self::INVOICE, 'layer_id' => '0193a1c2-7d4e-7f00-8a00-00000000c0ff', 'item_id' => $this->coupling, 'amount' => 1, 'created_at' => '2026-11-03T09:00:00Z'],
        ]);
        (new Settings)->set(ParkedSettings::KEY, ['values' => ['freightSettings' => ['defaultPct' => 2.5, 'units' => [['key' => 'europallet', 'label' => 'Europallet', 'ldm' => 0.4], ['label' => 'Kapot', 'ldm' => -1]]]], 'secrets' => []]);
    }

    public function test_takes_setting_rules_layer_freight_and_invoices_over_once(): void
    {
        $this->import()->assertSuccessful();

        $setup = app(FreightSetup::class)->config();
        $this->assertSame(250, $setup['default_pct_bp']);
        $this->assertSame([['key' => 'europallet', 'label' => 'Europallet', 'ldm' => '0.4']], $setup['units']);

        $rule = FreightRule::query()->where('article_id', $this->coupling)->sole();
        $this->assertSame(['per_eenheid', '120.0000', 'europallet'], [$rule->mode, $rule->per_quantity, $rule->unit]);
        $this->assertSame(450, FreightRule::query()->where('category_id', $this->category)->sole()->pct_bp);

        $layer = StockLayer::query()->findOrFail(self::LAYER);
        $this->assertSame([1234, 'factuur', self::MOVEMENT], [$layer->freight_cents, $layer->freight_source, $layer->movement_id]);

        $invoice = FreightInvoice::query()->sole();
        $this->assertSame(['V-1', 1234, 'Daan'], [$invoice->invoice_number, $invoice->amount_cents, $invoice->created_by_name]);
        $this->assertSame(1, FreightInvoiceLayer::query()->count(), 'a link to a layer that is not here is left out');

        // A second run changes nothing, also not what was changed here.
        app(FreightSetup::class)->save(300, FreightSetup::DEFAULT_UNITS);
        $this->import()->assertSuccessful();
        $this->assertSame(300, app(FreightSetup::class)->config()['default_pct_bp']);
        $this->assertSame(2, FreightRule::query()->count());
        $this->assertSame(1, FreightInvoice::query()->count());
        $this->assertSame(1, FreightInvoiceLayer::query()->count());
    }

    /** Runs the stock import as a pending command. */
    private function import(): PendingCommand
    {
        $command = $this->artisan('voorraad:import-oud');
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
