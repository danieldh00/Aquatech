<?php

namespace Tests\Feature\Fundament;

use App\Domains\Audit\AuditEntry;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Guards the in-between form of tenancy (ADR 0011): one organisation, tenant_id on every domain table and
 * models scoped to it.
 */
final class TenantColumnTest extends TestCase
{
    use RefreshDatabase;

    /** Laravel's own framework tables plus `tenants` itself. */
    private const WITHOUT_TENANT = [
        'migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
        'password_reset_tokens', 'invitation_tokens', 'sessions', 'tenants',
    ];

    public function test_there_is_exactly_one_organisation(): void
    {
        $this->assertSame(1, Tenant::query()->count());
    }

    public function test_every_domain_table_has_a_required_tenant_id(): void
    {
        $skip = "'".implode("','", self::WITHOUT_TENANT)."'";
        $rows = DB::select(
            "select t.table_name as value from information_schema.tables t
             where t.table_schema = current_schema() and t.table_type = 'BASE TABLE' and t.table_name not in ({$skip})
               and not exists (
                 select 1 from information_schema.columns c
                 where c.table_schema = t.table_schema and c.table_name = t.table_name
                   and c.column_name = 'tenant_id' and c.data_type = 'uuid' and c.is_nullable = 'NO')"
        );

        $this->assertSame([], array_map(static fn (mixed $row): mixed => is_object($row) ? (get_object_vars($row)['value'] ?? null) : $row, $rows));
    }

    public function test_new_rows_get_the_organisation_and_queries_are_scoped(): void
    {
        $user = User::factory()->create();
        $tenantId = app(Tenancy::class)->id();
        $this->assertSame($tenantId, $user->tenant_id);

        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('users')->where('id', $user->id)->update(['tenant_id' => $other->id]);

        $this->assertNull(User::query()->find($user->id));
        $this->assertSame(0, AuditEntry::query()->where('tenant_id', $other->id)->count());
    }
}
