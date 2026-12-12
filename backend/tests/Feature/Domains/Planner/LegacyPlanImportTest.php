<?php

namespace Tests\Feature\Domains\Planner;

use App\Domains\Klanten\Customer;
use App\Domains\Planner\Plan;
use App\Domains\Planner\PlannerData;
use App\Domains\Planner\Recognition\PlanRecognition;
use App\Domains\Planner\SprinklerEntry;
use App\Domains\Settings\Settings;
use App\Domains\WorkOrders\LegacyWorkOrderImport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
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

    public function test_the_drawings_of_the_measuring_corpus_wait_for_the_old_key_and_come_along_once(): void
    {
        $key = random_bytes(32);
        $planId = '0193a1c2-7d4e-7f00-8a00-00000000c002';
        DB::unprepared('CREATE TABLE oude_app_test.plan_recognitions (id uuid PRIMARY KEY, tenant_id uuid, user_id uuid, source text, plan_id uuid, corpus_image text, corpus_width bigint, corpus_height bigint, corpus_final text)');
        $row = static fn (string $id, string $plan, string $image): array => [
            'id' => $id, 'tenant_id' => self::OLD_TENANT, 'user_id' => self::STAFF, 'source' => 'plan', 'plan_id' => $plan, 'corpus_image' => $image,
            'corpus_width' => 640, 'corpus_height' => 480, 'corpus_final' => json_encode(['areas' => [['type' => 'lawn', 'points' => []]], 'elements' => [], 'metersPerPixel' => 0.05]),
        ];
        DB::table('oude_app_test.plan_recognitions')->insert([
            $row('0193a1c2-7d4e-7f00-8a00-00000000e001', $planId, LegacyWorkOrderImport::sealFile('tekening-bytes', $key, self::OLD_TENANT.':plan-corpus:'.$planId)),
            $row('0193a1c2-7d4e-7f00-8a00-00000000e002', '0193a1c2-7d4e-7f00-8a00-00000000c003', 'v1:kapot'),
        ]);
        config(['database.legacy_master_key_file' => '']);
        $this->assertSame(0, Artisan::call('planner:import-oud', ['--auto' => true]));
        $this->assertSame(0, PlanRecognition::query()->count());

        $keyFile = tempnam(sys_get_temp_dir(), 'sleutel');
        file_put_contents($keyFile, base64_encode($key));
        config(['database.legacy_master_key_file' => $keyFile]);
        User::factory()->withRole('installateur')->create(['email' => 'tekenaar@example.com']);
        $this->assertSame(0, Artisan::call('planner:import-oud', ['--auto' => true]));
        unlink($keyFile);

        $corpus = PlanRecognition::query()->sole();
        $this->assertSame($planId, $corpus->plan_id);
        $this->assertSame('tekening-bytes', Crypt::decryptString((string) $corpus->corpus_image));
        $this->assertSame([640, 480], [$corpus->corpus_width, $corpus->corpus_height]);
        $this->assertSame(0.05, data_get($corpus->corpus_final, 'metersPerPixel'));
        $this->assertTrue((new Settings)->isStored('plannerImport'), 'the unreadable drawing does not keep the step open');
        $this->assertSame(1, (new Settings)->array('plannerImport')['corpus_unreadable']);
    }
}
