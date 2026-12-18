<?php

namespace Tests\Feature\Domains\StockCounts;

use App\Domains\Settings\Settings;
use App\Domains\StockCounts\StockCount;
use App\Domains\StockCounts\StockCountEntry;
use App\Domains\StockCounts\StockCountLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\TestCase;

/** tellingen:import-oud (TAK-0098) reads a fake old schema in the transaction of the test, so nothing is left behind. */
final class LegacyStockCountImportTest extends TestCase
{
    use RefreshDatabase;
    use StockTestHelpers;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f001';

    private const string RUNNING = '0193a1c2-7d4e-7f00-8a00-00000000e001';

    private const string CLOSED = '0193a1c2-7d4e-7f00-8a00-00000000e002';

    private const string LINE_OPEN = '0193a1c2-7d4e-7f00-8a00-00000000e101';

    private const string LINE_UNKNOWN = '0193a1c2-7d4e-7f00-8a00-00000000e102';

    private const string LINE_CLOSED = '0193a1c2-7d4e-7f00-8a00-00000000e103';

    private string $coupling = '';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.legacy_schema' => 'oude_app_test']);
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA oude_app_test;
            CREATE TABLE oude_app_test.tenants (id uuid PRIMARY KEY, slug text, environment text, parent_id uuid, created_at timestamptz);
            CREATE TABLE oude_app_test.stock_counts (id uuid, tenant_id uuid, number text, kind text, status text, reference_date text, reference_year bigint, frozen_at text, scope text, threshold text, note text, summary text, created_by uuid, created_by_name text, closed_at text, closed_by uuid, closed_by_name text, created_at text);
            CREATE TABLE oude_app_test.stock_count_lines (id uuid, tenant_id uuid, count_id uuid, item_id uuid, code text, name text, unit text, ean text, location text, expected_qty double precision, unit_cost double precision, cost_source text, counted_qty double precision, counted_at text, counted_by uuid, counted_by_name text, status text, resolution text, expected_at_count double precision, moved_since double precision, difference double precision, movement_id uuid);
            CREATE TABLE oude_app_test.stock_count_entries (id uuid, tenant_id uuid, count_id uuid, line_id uuid, client_id text, qty double precision, counted_at text, user_id uuid, user_name text);
            SQL);
        DB::table('oude_app_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);
        $this->coupling = $this->article('KBI.20.12', 150)->id;
        $this->oldCount(self::CLOSED, 'TEL2025-001', 'jaar', 'afgesloten', 2025, '2025-12-31T23:00:00Z');
        $this->oldCount(self::RUNNING, 'TEL2026-001', 'tussentijds', 'tellen', 2026, '2026-12-10T08:00:00Z');
        DB::table('oude_app_test.stock_count_lines')->insert([
            $this->oldLine(self::LINE_CLOSED, self::CLOSED, $this->coupling, 10, 9),
            $this->oldLine(self::LINE_OPEN, self::RUNNING, $this->coupling, 9, null),
            $this->oldLine(self::LINE_UNKNOWN, self::RUNNING, '0193a1c2-7d4e-7f00-8a00-0000000099ff', 1, null),
        ]);
        DB::table('oude_app_test.stock_count_entries')->insert([
            $this->oldEntry('0193a1c2-7d4e-7f00-8a00-00000000e201', self::CLOSED, self::LINE_CLOSED, 'client-1', 9),
            $this->oldEntry('0193a1c2-7d4e-7f00-8a00-00000000e202', self::RUNNING, self::LINE_UNKNOWN, 'client-2', 1),
        ]);
    }

    public function test_dry_run_counts_without_writing(): void
    {
        $this->import(['--dry-run' => true])->assertSuccessful()->expectsOutputToContain('Proefrun');

        $this->assertSame(0, StockCount::query()->count());
    }

    public function test_imports_counts_lines_and_entries_with_the_same_ids(): void
    {
        $this->import()->assertSuccessful();

        $running = StockCount::query()->findOrFail(self::RUNNING);
        $this->assertSame('tellen', $running->status);
        $this->assertSame(['A-01'], $running->locations);
        $this->assertSame(5000, $running->threshold_cents);
        $this->assertSame(10, $running->threshold_pct);
        $closed = StockCount::query()->findOrFail(self::CLOSED);
        $this->assertSame('afgesloten', $closed->status);
        $this->assertSame(['difference_cents' => -150], $closed->summary);

        // The line of an article that is not here is skipped, with its entry.
        $this->assertSame(2, StockCountLine::query()->count());
        $line = StockCountLine::query()->findOrFail(self::LINE_CLOSED);
        $this->assertSame('9.0000', $line->counted_qty);
        $this->assertSame(150, $line->unit_cost_cents);
        $this->assertSame(1, StockCountEntry::query()->count());
        $this->assertSame(self::LINE_CLOSED, StockCountEntry::query()->sole()->line_id);
    }

    public function test_a_second_run_adds_nothing_and_a_second_running_count_is_skipped(): void
    {
        $this->import()->assertSuccessful();
        $this->import()->assertSuccessful();
        $this->assertSame(2, StockCount::query()->count());
        $this->assertSame(2, StockCountLine::query()->count());

        // A count that runs in the new app already: an old running count is skipped.
        StockCount::query()->where('status', 'tellen')->delete();
        $new = new StockCount;
        $new->forceFill(['number' => 'TEL2026-009', 'kind' => 'tussentijds', 'status' => 'tellen', 'reference_date' => '2026-12-15', 'reference_year' => 2026, 'frozen_at' => now()])->save();
        $this->import()->assertSuccessful();
        $this->assertFalse(StockCount::query()->whereKey(self::RUNNING)->exists());
    }

    public function test_auto_waits_for_the_articles_and_runs_once(): void
    {
        DB::table('stock_count_lines')->delete();
        DB::table('articles')->delete();
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertFalse((new Settings)->isStored('stockCountImport'));

        $this->article('KBI.20.12', 150, ['id' => $this->coupling]);
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertTrue((new Settings)->isStored('stockCountImport'));
        $this->assertSame(2, StockCount::query()->count());

        StockCount::query()->delete();
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(0, StockCount::query()->count());
    }

    private function oldCount(string $id, string $number, string $kind, string $status, int $year, string $frozen): void
    {
        DB::table('oude_app_test.stock_counts')->insert([
            'id' => $id, 'tenant_id' => self::OLD_TENANT, 'number' => $number, 'kind' => $kind, 'status' => $status, 'reference_date' => substr($frozen, 0, 10), 'reference_year' => $year,
            'frozen_at' => $frozen, 'scope' => $kind === 'tussentijds' ? '["A-01"]' : '[]', 'threshold' => '{"amount":50,"pct":10}', 'note' => '',
            'summary' => $status === 'afgesloten' ? '{"difference_cents":-150}' : '{}', 'created_by' => null, 'created_by_name' => 'Daan',
            'closed_at' => $status === 'afgesloten' ? $frozen : null, 'closed_by' => null, 'closed_by_name' => $status === 'afgesloten' ? 'Daan' : '', 'created_at' => $frozen,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function oldLine(string $id, string $countId, string $articleId, float $expected, ?float $counted): array
    {
        return [
            'id' => $id, 'tenant_id' => self::OLD_TENANT, 'count_id' => $countId, 'item_id' => $articleId, 'code' => 'KBI.20.12', 'name' => 'Koppeling', 'unit' => 'st', 'ean' => '',
            'location' => 'A-01', 'expected_qty' => $expected, 'unit_cost' => 1.5, 'cost_source' => 'fifo', 'counted_qty' => $counted, 'counted_at' => $counted === null ? null : '2026-12-10T09:00:00Z',
            'counted_by' => null, 'counted_by_name' => '', 'status' => $counted === null ? 'open' : 'geteld', 'resolution' => null, 'expected_at_count' => null, 'moved_since' => null,
            'difference' => null, 'movement_id' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function oldEntry(string $id, string $countId, string $lineId, string $clientId, float $quantity): array
    {
        return ['id' => $id, 'tenant_id' => self::OLD_TENANT, 'count_id' => $countId, 'line_id' => $lineId, 'client_id' => $clientId, 'qty' => $quantity, 'counted_at' => '2026-12-10T09:00:00Z', 'user_id' => null, 'user_name' => 'Daan'];
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function import(array $options = []): PendingCommand
    {
        $command = $this->artisan('tellingen:import-oud', $options);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
