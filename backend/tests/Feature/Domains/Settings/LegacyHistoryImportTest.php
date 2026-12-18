<?php

namespace Tests\Feature\Domains\Settings;

use App\Domains\Audit\AuditEntry;
use App\Domains\Planner\PlanHistory;
use App\Domains\Settings\AiUsage;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/** historie:import-oud (TAK-0098) reads a fake old schema in the transaction of the test, so nothing is left behind. */
final class LegacyHistoryImportTest extends TestCase
{
    use RefreshDatabase;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f001';

    private const string OLD_STAFF = '0193a1c2-7d4e-7f00-8a00-00000000a001';

    private const string OLD_CUSTOMER = '0193a1c2-7d4e-7f00-8a00-00000000a002';

    private const string PLAN = '0193a1c2-7d4e-7f00-8a00-00000000b001';

    private const string HISTORY = '0193a1c2-7d4e-7f00-8a00-00000000c001';

    private const string AUDIT = '0193a1c2-7d4e-7f00-8a00-00000000d001';

    private const string USAGE = '0193a1c2-7d4e-7f00-8a00-00000000e001';

    private string $staffId = '';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.legacy_schema' => 'oude_app_test']);
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA oude_app_test;
            CREATE TABLE oude_app_test.tenants (id uuid PRIMARY KEY, slug text, environment text, parent_id uuid, created_at timestamptz);
            CREATE TABLE oude_app_test.users (id uuid, tenant_id uuid, email text);
            CREATE TABLE oude_app_test.history (id uuid, tenant_id uuid, user_id uuid, plan_id uuid, action text, title text, customer text, address text, summary text, snapshot text, ip text, created_at timestamptz, updated_at timestamptz);
            CREATE TABLE oude_app_test.ai_usage (id uuid, tenant_id uuid, user_id uuid, feature text, model text, status text, input_tokens bigint, output_tokens bigint, cache_read_tokens bigint, cache_write_tokens bigint, duration_ms bigint, cost_usd_micro bigint, cost_eur_micro bigint, detail text, created_at timestamptz);
            CREATE TABLE oude_app_test.audit (id uuid, tenant_id uuid, user_id uuid, action text, detail text, ip text, created_at timestamptz);
            SQL);
        DB::table('oude_app_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);
        $this->staffId = User::factory()->create(['email' => 'Piet@Example.nl'])->id;
        DB::table('oude_app_test.users')->insert([
            ['id' => self::OLD_STAFF, 'tenant_id' => self::OLD_TENANT, 'email' => 'piet@example.nl'],
            ['id' => self::OLD_CUSTOMER, 'tenant_id' => self::OLD_TENANT, 'email' => 'klant@example.nl'],
        ]);
        DB::table('oude_app_test.history')->insert([
            $this->history(self::HISTORY, self::OLD_STAFF, self::PLAN, 'aangemaakt'),
            $this->history('0193a1c2-7d4e-7f00-8a00-00000000c002', self::OLD_CUSTOMER, self::PLAN, 'bijgewerkt'),
            // No plan: has no place in the timeline here.
            $this->history('0193a1c2-7d4e-7f00-8a00-00000000c003', self::OLD_STAFF, null, 'ingediend'),
        ]);
        DB::table('oude_app_test.ai_usage')->insert([
            'id' => self::USAGE, 'tenant_id' => self::OLD_TENANT, 'user_id' => self::OLD_STAFF, 'feature' => 'plan_analyse', 'model' => 'model-x', 'status' => 'ok',
            'input_tokens' => 2400, 'output_tokens' => 6500, 'cache_read_tokens' => 0, 'cache_write_tokens' => 10, 'duration_ms' => 900,
            'cost_usd_micro' => 140000, 'cost_eur_micro' => 130000, 'detail' => '{}', 'created_at' => '2026-12-01T10:00:00Z',
        ]);
        DB::table('oude_app_test.audit')->insert([
            'id' => self::AUDIT, 'tenant_id' => self::OLD_TENANT, 'user_id' => self::OLD_STAFF, 'action' => 'update_uitrolvenster',
            'detail' => '{"windowStart":"02:00","nested":{"a":1}}', 'ip' => '192.0.2.1', 'created_at' => '2026-11-30T09:00:00Z',
        ]);
    }

    public function test_dry_run_counts_without_writing(): void
    {
        $this->import(['--dry-run' => true])->assertSuccessful()->expectsOutputToContain('Proefrun');

        $this->assertSame(0, PlanHistory::query()->count());
        $this->assertSame(0, AiUsage::query()->count());
    }

    public function test_takes_plan_history_ai_usage_and_audit_over_with_the_same_ids(): void
    {
        $this->import()->assertSuccessful();

        $entry = PlanHistory::query()->findOrFail(self::HISTORY);
        $this->assertSame(self::PLAN, $entry->plan_id);
        $this->assertSame($this->staffId, $entry->user_id);
        $this->assertSame(['zones' => 2], $entry->summary);
        $this->assertSame(['areas' => []], $entry->snapshot);
        $this->assertSame('2026-12-01T09:00:00+00:00', $entry->created_at?->toIso8601String());
        // A customer is no staff account here: the step comes along without user.
        $this->assertNull(PlanHistory::query()->findOrFail('0193a1c2-7d4e-7f00-8a00-00000000c002')->user_id);
        $this->assertSame(2, PlanHistory::query()->count());

        $usage = AiUsage::query()->findOrFail(self::USAGE);
        $this->assertSame(130000, $usage->cost_eur_micro);
        $this->assertSame($this->staffId, $usage->user_id);

        $audit = AuditEntry::query()->findOrFail(self::AUDIT);
        $this->assertSame('oud.update_uitrolvenster', $audit->event);
        $this->assertEquals(['windowStart' => '02:00', 'nested' => '{"a":1}'], $audit->context);
        $this->assertSame('192.0.2.1', $audit->ip_address);
    }

    public function test_a_second_run_adds_nothing(): void
    {
        $this->import()->assertSuccessful();
        $this->import()->assertSuccessful();

        $this->assertSame(2, PlanHistory::query()->count());
        $this->assertSame(1, AiUsage::query()->count());
        $this->assertSame(1, AuditEntry::query()->whereKey(self::AUDIT)->count());
    }

    public function test_auto_runs_once(): void
    {
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertTrue((new Settings)->isStored('historyImport'));

        AiUsage::query()->delete();
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(0, AiUsage::query()->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function history(string $id, string $userId, ?string $planId, string $action): array
    {
        return [
            'id' => $id, 'tenant_id' => self::OLD_TENANT, 'user_id' => $userId, 'plan_id' => $planId, 'action' => $action, 'title' => 'Tuin achter',
            'customer' => '', 'address' => '', 'summary' => '{"zones":2}', 'snapshot' => '{"areas":[]}', 'ip' => '',
            'created_at' => '2026-12-01T09:00:00Z', 'updated_at' => '2026-12-01T09:00:00Z',
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function import(array $options = []): PendingCommand
    {
        $command = $this->artisan('historie:import-oud', $options);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
