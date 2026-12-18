<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Articles\Article;
use App\Domains\Settings\Settings;
use App\Domains\Stock\LegacyStockImport;
use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockMovement;
use App\Domains\Stock\StockReservation;
use App\Support\Legacy\LegacyLinks;
use App\Support\Legacy\LegacySchema;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\Support\OrderRows;
use Tests\TestCase;

/** voorraad:import-oud reads a fake old schema in the transaction of the test, so nothing is left behind. */
final class LegacyStockImportTest extends TestCase
{
    use OrderRows;
    use RefreshDatabase;
    use StockTestHelpers;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f001';

    private const string WORK_ORDER = '0193a1c2-7d4e-7f00-8a00-00000000aa01';

    private const string WEB_ORDER = '0193a1c2-7d4e-7f00-8a00-00000000aa02';

    private string $coupling = '';

    private string $pipe = '';

    private string $group = '';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.legacy_schema' => 'oude_app_test']);
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA oude_app_test;
            CREATE TABLE oude_app_test.tenants (id uuid PRIMARY KEY, slug text, environment text, parent_id uuid, created_at timestamptz);
            CREATE TABLE oude_app_test.stock_items (id uuid, tenant_id uuid, is_group bigint, on_hand numeric, min_qty numeric, reorder_qty numeric, location text, created_at timestamptz, updated_at timestamptz);
            CREATE TABLE oude_app_test.stock_layers (id uuid, tenant_id uuid, item_id uuid, received_at timestamptz, qty numeric, remaining numeric, unit_cost numeric, source text, created_at timestamptz);
            CREATE TABLE oude_app_test.stock_movements (id uuid, tenant_id uuid, item_id uuid, kind text, qty numeric, balance numeric, work_order_id uuid, source text, note text, user_id uuid, user_name text, created_at timestamptz);
            CREATE TABLE oude_app_test.stock_reservations (tenant_id uuid, item_id uuid, work_order_id uuid, web_order_id uuid, qty numeric, updated_at timestamptz);
            SQL);
        DB::table('oude_app_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);
        $this->coupling = $this->article('KBI.20.12', 150)->id;
        $this->pipe = $this->article('PE.32', null)->id;
        $this->group = $this->article('KBI', null)->id;
        $this->oldItem($this->coupling, 12.5, 5, 20, 'A-03');
        $this->oldItem($this->pipe, 7, 0, null, '');
        $this->oldItem($this->group, 0, 0, null, '', 1);
        DB::table('oude_app_test.stock_layers')->insert([
            $this->oldLayer('0193a1c2-7d4e-7f00-8a00-00000000c001', $this->coupling, 10, 8, 1.2, 'ontvangst'),
            $this->oldLayer('0193a1c2-7d4e-7f00-8a00-00000000c002', $this->coupling, 3, 3, 1.5, 'telling'),
            $this->oldLayer('0193a1c2-7d4e-7f00-8a00-00000000c003', $this->coupling, 4, 0, 1.0, 'ontvangst'),
        ]);
        DB::table('oude_app_test.stock_movements')->insert([
            ['id' => '0193a1c2-7d4e-7f00-8a00-00000000d001', 'tenant_id' => self::OLD_TENANT, 'item_id' => $this->coupling, 'kind' => 'ontvangst', 'qty' => 10, 'balance' => 10,
                'work_order_id' => null, 'source' => 'inkoop:IO2026-0001', 'note' => '', 'user_id' => null, 'user_name' => 'Daan', 'created_at' => '2026-11-01T09:00:00Z'],
            ['id' => '0193a1c2-7d4e-7f00-8a00-00000000d002', 'tenant_id' => self::OLD_TENANT, 'item_id' => '0193a1c2-7d4e-7f00-8a00-0000000099ff', 'kind' => 'ontvangst', 'qty' => 1, 'balance' => 1,
                'work_order_id' => null, 'source' => '', 'note' => '', 'user_id' => null, 'user_name' => '', 'created_at' => '2026-11-01T09:00:00Z'],
        ]);
        DB::table('oude_app_test.stock_reservations')->insert([
            ['tenant_id' => self::OLD_TENANT, 'item_id' => $this->coupling, 'work_order_id' => self::WORK_ORDER, 'web_order_id' => null, 'qty' => 2, 'updated_at' => '2026-12-01T09:00:00Z'],
            ['tenant_id' => self::OLD_TENANT, 'item_id' => $this->pipe, 'work_order_id' => null, 'web_order_id' => self::WEB_ORDER, 'qty' => 1.5, 'updated_at' => '2026-12-01T09:00:00Z'],
            ['tenant_id' => self::OLD_TENANT, 'item_id' => $this->pipe, 'work_order_id' => null, 'web_order_id' => null, 'qty' => 1, 'updated_at' => '2026-12-01T09:00:00Z'],
        ]);
        $this->workOrderRow(self::WORK_ORDER);
        $this->webOrderRow(self::WEB_ORDER);
    }

    public function test_dry_run_counts_without_writing(): void
    {
        $this->import(['--dry-run' => true])->assertSuccessful()->expectsOutputToContain('Proefrun');

        $this->assertSame(0, StockLevel::query()->count());
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_imports_levels_open_layers_movements_and_reservations(): void
    {
        $this->import()->assertSuccessful();

        $level = StockLevel::query()->where('article_id', $this->coupling)->sole();
        $this->assertSame('12.5000', $level->on_hand);
        $this->assertSame('5.0000', $level->min_qty);
        $this->assertSame('20.0000', $level->reorder_qty);
        $this->assertSame('A-03', $level->location);
        $this->assertSame(2, StockLevel::query()->count(), 'a group has no stock');

        // 8 + 3 left in two layers; the 1.5 that they do not cover becomes a start layer at the cost price of the article.
        $layers = StockLayer::query()->where('article_id', $this->coupling)->orderBy('received_at')->get();
        $this->assertSame(['8.0000', '3.0000', '1.5000'], $layers->pluck('remaining')->all());
        $this->assertSame([120, 150, 150], $layers->pluck('unit_cost_cents')->all());
        $this->assertSame('beginstand', $layers->last()?->source);
        $start = StockLayer::query()->where('article_id', $this->pipe)->sole();
        $this->assertSame('7.0000', $start->remaining);
        $this->assertNull($start->unit_cost_cents);

        $this->assertSame(1, StockMovement::query()->count());
        $this->assertSame('inkoop:IO2026-0001', StockMovement::query()->sole()->source);

        $this->assertSame(2, StockReservation::query()->count());
        $this->assertSame('2.0000', StockReservation::query()->where('work_order_id', self::WORK_ORDER)->sole()->quantity);
        $this->assertSame('1.5000', StockReservation::query()->where('web_order_id', self::WEB_ORDER)->sole()->quantity);
    }

    public function test_a_second_run_keeps_bookings_made_in_the_new_app(): void
    {
        $this->import()->assertSuccessful();
        StockLevel::query()->where('article_id', $this->coupling)->update(['on_hand' => '99.0000']);

        $this->import()->assertSuccessful();

        $this->assertSame('99.0000', StockLevel::query()->where('article_id', $this->coupling)->sole()->on_hand);
        $this->assertSame(4, StockLayer::query()->count());
        $this->assertSame(2, StockReservation::query()->count());
        $this->assertSame(1, StockMovement::query()->count());
    }

    public function test_reservations_and_links_wait_for_orders_that_come_later(): void
    {
        DB::table('work_orders')->delete();
        DB::table('web_orders')->delete();
        DB::table('oude_app_test.stock_movements')->insert([
            'id' => '0193a1c2-7d4e-7f00-8a00-00000000d003', 'tenant_id' => self::OLD_TENANT, 'item_id' => $this->coupling, 'kind' => 'afboeking', 'qty' => -1, 'balance' => 9,
            'work_order_id' => self::WORK_ORDER, 'source' => 'gereed', 'note' => '', 'user_id' => null, 'user_name' => '', 'created_at' => '2026-11-02T09:00:00Z',
        ]);

        $this->import()->assertSuccessful();
        $this->assertSame(0, StockReservation::query()->count(), 'a reservation waits for its order');
        $this->assertNull(StockMovement::query()->whereKey('0193a1c2-7d4e-7f00-8a00-00000000d003')->sole()->work_order_id);

        // The work orders and web orders come over later; their importers restore what waited.
        $this->workOrderRow(self::WORK_ORDER);
        $this->webOrderRow(self::WEB_ORDER);
        $legacy = LegacySchema::fromConfig();
        $this->assertSame(2, app(LegacyStockImport::class)->restoreReservations($legacy, self::OLD_TENANT));
        $this->assertSame(1, LegacyLinks::restore($legacy, self::OLD_TENANT, app(Tenancy::class)->id()));

        $this->assertSame('2.0000', StockReservation::query()->where('work_order_id', self::WORK_ORDER)->sole()->quantity);
        $this->assertSame('1.5000', StockReservation::query()->where('web_order_id', self::WEB_ORDER)->sole()->quantity);
        $this->assertSame(self::WORK_ORDER, StockMovement::query()->whereKey('0193a1c2-7d4e-7f00-8a00-00000000d003')->sole()->work_order_id);
        $this->assertSame(0, app(LegacyStockImport::class)->restoreReservations($legacy, self::OLD_TENANT), 'a second run adds nothing');
    }

    public function test_auto_waits_for_the_articles_and_runs_once(): void
    {
        Article::query()->delete();
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(0, StockLevel::query()->count());
        $this->assertFalse((new Settings)->isStored('stockImport'));

        $this->article('KBI.20.12', 150, ['id' => $this->coupling]);
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertTrue((new Settings)->isStored('stockImport'));
        $this->assertGreaterThan(0, StockLevel::query()->count());

        StockLevel::query()->delete();
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(0, StockLevel::query()->count());
    }

    private function oldItem(string $id, float $onHand, float $minimum, ?float $reorder, string $location, int $isGroup = 0): void
    {
        DB::table('oude_app_test.stock_items')->insert([
            'id' => $id, 'tenant_id' => self::OLD_TENANT, 'is_group' => $isGroup, 'on_hand' => $onHand, 'min_qty' => $minimum, 'reorder_qty' => $reorder,
            'location' => $location, 'created_at' => '2026-10-01T09:00:00Z', 'updated_at' => '2026-11-01T09:00:00Z',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function oldLayer(string $id, string $articleId, float $quantity, float $remaining, float $cost, string $source): array
    {
        return [
            'id' => $id, 'tenant_id' => self::OLD_TENANT, 'item_id' => $articleId, 'received_at' => '2026-11-0'.(substr($id, -1)).'T09:00:00Z', 'qty' => $quantity,
            'remaining' => $remaining, 'unit_cost' => $cost, 'source' => $source, 'created_at' => '2026-11-01T09:00:00Z',
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function import(array $options = []): PendingCommand
    {
        $command = $this->artisan('voorraad:import-oud', $options);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
