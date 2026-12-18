<?php

namespace Tests\Feature\Fundament;

use App\Domains\Monitoring\MonitoringChecks;
use App\Domains\Monitoring\MonitoringSettings;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OrderRows;
use Tests\TestCase;

/**
 * Migration 0646 (Melding: TAK-0199): orphan links are cleaned before the keys come, so the migration cannot fail on
 * existing data; afterwards a link to a missing work order or web order is refused and deleting the order follows the
 * ON DELETE rule.
 */
final class WorkAndWebOrderForeignKeysTest extends TestCase
{
    use OrderRows;
    use RefreshDatabase;

    public function test_bewaking_is_quiet_without_cleaned_links(): void
    {
        $this->assertTrue($this->cleanedLinksCheck()['ok']);
    }

    public function test_the_migration_cleans_orphans_and_then_holds_the_links(): void
    {
        $migration = require database_path('migrations/0646_add_foreign_keys_to_work_and_web_orders.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up') && method_exists($migration, 'down'));
        $migration->down();

        $tenantId = app(Tenancy::class)->id();
        $article = (string) Str::uuid();
        DB::table('articles')->insert(['id' => $article, 'tenant_id' => $tenantId, 'code' => 'KBI.20', 'name' => 'Koppeling', 'created_at' => now(), 'updated_at' => now()]);
        $workOrder = $this->workOrderRow();
        $kept = (string) Str::uuid();
        $orphan = (string) Str::uuid();
        DB::table('stock_reservations')->insert([
            ['id' => $kept, 'tenant_id' => $tenantId, 'article_id' => $article, 'work_order_id' => $workOrder, 'web_order_id' => null, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => $orphan, 'tenant_id' => $tenantId, 'article_id' => $article, 'work_order_id' => (string) Str::uuid(), 'web_order_id' => null, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $quoteLess = $this->workOrderRow();
        DB::table('work_orders')->where('id', $quoteLess)->update(['quote_id' => (string) Str::uuid()]);

        $migration->up();

        $this->assertSame([$kept], DB::table('stock_reservations')->pluck('id')->all(), 'a reservation without its order is deleted');
        $this->assertNull(DB::table('work_orders')->where('id', $quoteLess)->value('quote_id'), 'a link to a missing quote becomes empty');

        // Nothing is lost: the deleted reservation (whole row) and the emptied link (old value) are kept, and Bewaking shows them.
        $copies = DB::table('fk_orphans')->orderBy('table_name')->get(['table_name', 'column_name', 'row_id', 'action', 'old_values']);
        $this->assertSame([['stock_reservations', 'work_order_id', $orphan, 'deleted'], ['work_orders', 'quote_id', $quoteLess, 'emptied']],
            $copies->map(static fn (object $row): array => [$row->table_name, $row->column_name, $row->row_id, $row->action])->all());
        $reservation = json_decode(is_string($copies[0]->old_values) ? $copies[0]->old_values : '', true);
        $this->assertIsArray($reservation);
        $this->assertSame($article, $reservation['article_id']);
        $check = $this->cleanedLinksCheck();
        $this->assertFalse($check['ok']);
        $this->assertStringContainsString('2 koppeling(en)', $check['message'] ?? '');
        $this->assertStringContainsString('fk_orphans', $check['message'] ?? '');

        DB::table('work_orders')->where('id', $workOrder)->delete();
        $this->assertSame(0, DB::table('stock_reservations')->count(), 'deleting a work order removes its reservations');

        $this->expectException(QueryException::class);
        DB::table('work_orders')->where('id', $quoteLess)->update(['quote_id' => (string) Str::uuid()]);
    }

    /**
     * The Bewaking check "Opgeruimde koppelingen (databasesleutels)".
     *
     * @return array{ok: bool, skip?: bool, severity?: string, message?: string, info?: string}
     */
    private function cleanedLinksCheck(): array
    {
        foreach (app(MonitoringChecks::class)->all() as $check) {
            if ($check['key'] === 'koppelingen-opgeruimd') {
                return $check['run'](app(MonitoringSettings::class)->config());
            }
        }
        $this->fail('The check koppelingen-opgeruimd is missing.');
    }
}
