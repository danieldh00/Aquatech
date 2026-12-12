<?php

namespace Tests\Feature\Domains\Planner;

use App\Domains\Klanten\Customer;
use App\Domains\Planner\Plan;
use App\Domains\Planner\PlannerData;
use App\Domains\Planner\SprinklerEntry;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * planner:import-oud (ADR 0075): plans keep their id and find their owner again; a plan whose staff member is not here
 * yet waits for a later start. The old schema is faked in the same transaction as the test.
 */
final class LegacyPlanImportTest extends TestCase
{
    use RefreshDatabase;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f001';

    private const string STAFF = '0193a1c2-7d4e-7f00-8a00-00000000a001';

    private const string CUSTOMER = '0193a1c2-7d4e-7f00-8a00-00000000a002';

    private const string GUEST = '0193a1c2-7d4e-7f00-8a00-00000000a003';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.legacy_schema' => 'oude_app_test']);
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA oude_app_test;
            CREATE TABLE oude_app_test.tenants (id uuid PRIMARY KEY, slug text, environment text, parent_id uuid, created_at timestamptz);
            CREATE TABLE oude_app_test.users (id uuid PRIMARY KEY, tenant_id uuid, email text, kind text, disabled bigint);
            CREATE TABLE oude_app_test.plans (
                id uuid PRIMARY KEY, tenant_id uuid, owner_id uuid, title text, customer text, address text, data text,
                review_status text, review_question text, review_requested_at timestamptz, reviewed_at timestamptz,
                submitted_via text, archived_at timestamptz, deleted_at timestamptz, created_at timestamptz, updated_at timestamptz
            );
            CREATE TABLE oude_app_test.sprinkler_library (id uuid PRIMARY KEY, tenant_id uuid, kind text, key text, data text);
            SQL);
        DB::table('oude_app_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);
        DB::table('oude_app_test.users')->insert([
            ['id' => self::STAFF, 'tenant_id' => self::OLD_TENANT, 'email' => 'Tekenaar@Example.com', 'kind' => 'account', 'disabled' => 0],
            ['id' => self::CUSTOMER, 'tenant_id' => self::OLD_TENANT, 'email' => 'klant@example.com', 'kind' => 'account', 'disabled' => 0],
            ['id' => self::GUEST, 'tenant_id' => self::OLD_TENANT, 'email' => '', 'kind' => 'gast', 'disabled' => 0],
        ]);
        $plan = static fn (string $id, string $owner, array $extra = []): array => [
            'id' => $id, 'tenant_id' => self::OLD_TENANT, 'owner_id' => $owner, 'title' => 'Plan '.substr($id, -1), 'customer' => 'Jansen', 'address' => 'Dorpsstraat 1',
            'data' => json_encode(['areas' => [], 'elements' => [], 'sprinklers' => [], 'zones' => [], 'background' => 'data:image/png;base64,AAAA']),
            'review_status' => 'goedgekeurd', 'review_question' => '', 'submitted_via' => '', 'deleted_at' => null, 'created_at' => '2026-05-01T10:00:00Z', 'updated_at' => '2026-05-02T10:00:00Z',
            ...$extra,
        ];
        DB::table('oude_app_test.plans')->insert([
            $plan('0193a1c2-7d4e-7f00-8a00-00000000c001', self::STAFF),
            $plan('0193a1c2-7d4e-7f00-8a00-00000000c002', self::CUSTOMER),
            $plan('0193a1c2-7d4e-7f00-8a00-00000000c003', self::GUEST, ['submitted_via' => 'tekening']),
            $plan('0193a1c2-7d4e-7f00-8a00-00000000c004', self::STAFF, ['deleted_at' => '2026-06-01T00:00:00Z']),
            $plan('0193a1c2-7d4e-7f00-8a00-00000000c005', self::GUEST, ['data' => 'kapot']),
        ]);
        DB::table('oude_app_test.sprinkler_library')->insert([
            'id' => '0193a1c2-7d4e-7f00-8a00-00000000d001', 'tenant_id' => self::OLD_TENANT, 'kind' => 'nozzle', 'key' => 'eigen-12',
            'data' => json_encode(['key' => 'eigen-12', 'group' => 'spray']),
        ]);
        $customer = new Customer;
        $customer->forceFill(['id' => self::CUSTOMER, 'name' => 'Jansen', 'email' => 'klant@example.com'])->save();
    }

    public function test_waits_for_the_staff_member_and_takes_everything_over_once(): void
    {
        $this->assertSame(0, Artisan::call('planner:import-oud', ['--auto' => true]));
        $this->assertSame(['0193a1c2-7d4e-7f00-8a00-00000000c002', '0193a1c2-7d4e-7f00-8a00-00000000c003'], Plan::query()->orderBy('id')->pluck('id')->all());
        $this->assertFalse((new Settings)->isStored('plannerImport'));

        $byCustomer = Plan::query()->findOrFail('0193a1c2-7d4e-7f00-8a00-00000000c002');
        $this->assertSame(self::CUSTOMER, $byCustomer->customer_id);
        $this->assertNull($byCustomer->owner_id);
        $this->assertSame('goedgekeurd', $byCustomer->review_status);
        $this->assertSame('data:image/png;base64,AAAA', Plan::query()->whereKey($byCustomer->id)->value('background'));
        $this->assertArrayNotHasKey('background', $byCustomer->data);
        $this->assertSame('tekening', Plan::query()->whereKey('0193a1c2-7d4e-7f00-8a00-00000000c003')->value('submitted_via'));
        $this->assertSame(1, SprinklerEntry::query()->count());

        $staff = User::factory()->withRole('installateur')->create(['email' => 'tekenaar@example.com']);
        $this->assertSame(0, Artisan::call('planner:import-oud', ['--auto' => true]));
        $this->assertSame($staff->id, Plan::query()->whereKey('0193a1c2-7d4e-7f00-8a00-00000000c001')->value('owner_id'));
        $this->assertSame(3, Plan::query()->count());
        $this->assertSame(1, SprinklerEntry::query()->count());
        $this->assertTrue((new Settings)->isStored('plannerImport'));

        // Done: a next start does nothing.
        $this->assertSame(0, Artisan::call('planner:import-oud', ['--auto' => true]));
        $this->assertSame(3, Plan::query()->count());

        // The own nozzle reaches the planner core.
        $library = $this->app->make(PlannerData::class)->forKernel()['library'];
        $this->assertSame([['key' => 'eigen-12', 'group' => 'spray']], $library['nozzles'] ?? null);
    }

    public function test_dry_run_counts_and_saves_nothing(): void
    {
        $command = $this->artisan('planner:import-oud', ['--dry-run' => true]);
        assert($command instanceof PendingCommand);
        $command->expectsOutputToContain('Proefrun')->assertSuccessful();
        $this->assertSame(0, Plan::query()->count());
        $this->assertSame(0, SprinklerEntry::query()->count());
    }

    public function test_without_old_database_nothing_happens(): void
    {
        config(['database.legacy_schema' => 'bestaat_niet']);
        $command = $this->artisan('planner:import-oud', ['--auto' => true]);
        assert($command instanceof PendingCommand);
        $command->assertSuccessful();
        $this->assertSame(0, Plan::query()->count());
    }

    public function test_a_second_import_while_one_runs_skips_instead_of_taking_plans_over_twice(): void
    {
        $lock = Cache::lock('planner:import-oud', 60);
        $this->assertTrue($lock->get());
        try {
            $command = $this->artisan('planner:import-oud', ['--auto' => true]);
            assert($command instanceof PendingCommand);
            $command->expectsOutputToContain('al overgenomen')->assertSuccessful()->run();
            $this->assertSame(0, Plan::query()->count());
        } finally {
            $lock->release();
        }
        $this->assertSame(0, Artisan::call('planner:import-oud', ['--auto' => true]));
        $this->assertSame(2, Plan::query()->count());
    }
}
