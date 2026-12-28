<?php

namespace Tests\Feature\Fundament;

use App\Domains\Quotes\DocumentKind;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Row-level security per organisation (ADR 0162, Melding: TAK-0306). The test connection is a superuser and bypasses
 * every policy, so the behaviour is checked as a throwaway role that is like the runtime role `app`: no owner, no
 * superuser, no BYPASSRLS. The role exists only inside the test's transaction.
 */
final class RowLevelSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_table_with_tenant_id_has_the_tenant_policy(): void
    {
        $rows = DB::select(
            "select c.relname as name from pg_class c
             join pg_namespace n on n.oid = c.relnamespace
             join pg_attribute a on a.attrelid = c.oid and a.attname = 'tenant_id' and not a.attisdropped
             where n.nspname = current_schema() and c.relkind = 'r'
               and not (c.relrowsecurity and exists (
                 select 1 from pg_policy p where p.polrelid = c.oid and p.polname = 'tenant_isolation'
                   and pg_get_expr(p.polqual, p.polrelid) like '%app.tenant_id%'
                   and pg_get_expr(p.polwithcheck, p.polrelid) like '%app.tenant_id%'))
             order by c.relname"
        );

        $this->assertSame([], array_map(static fn (mixed $row): mixed => is_object($row) ? (get_object_vars($row)['name'] ?? null) : $row, $rows), 'Every table with tenant_id needs ENABLE ROW LEVEL SECURITY and the policy tenant_isolation (see migration 0649).');
        // The check above must have something to check.
        $this->assertGreaterThan(50, DB::table('pg_policy')->where('polname', 'tenant_isolation')->count());
    }

    public function test_the_runtime_role_sees_only_rows_of_the_organisation_its_connection_set(): void
    {
        $own = User::factory()->create(['email' => 'eigen@example.nl']);
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        $foreignId = User::factory()->create(['email' => 'ander@example.nl'])->id;
        DB::table('users')->where('id', $foreignId)->update(['tenant_id' => $other->id]);

        $this->actAsRuntimeRole();

        // Without app.tenant_id: no rows at all, and no row can be written.
        DB::select("select set_config('app.tenant_id', '', true)");
        $this->assertSame(0, DB::table('users')->count());

        // As the other organisation: none of the own organisation's rows.
        DB::select("select set_config('app.tenant_id', ?, true)", [$other->id]);
        $this->assertSame([$foreignId], DB::table('users')->pluck('id')->all());
        $this->assertSame(0, DB::table('users')->where('id', $own->id)->update(['name' => 'Overschreven']));

        // As the own organisation: its rows, never the other's; writing a row for another organisation is refused.
        DB::select("select set_config('app.tenant_id', ?, true)", [$own->tenant_id]);
        $this->assertSame([$own->id], DB::table('users')->pluck('id')->all());
        DB::statement('savepoint vreemd');
        try {
            DB::table('users')->where('id', $own->id)->update(['tenant_id' => $other->id]);
            $this->fail('Moving a row to another organisation must be refused.');
        } catch (QueryException $error) {
            $this->assertStringContainsString('row-level security', $error->getMessage());
            DB::statement('rollback to savepoint vreemd');
        }
    }

    public function test_the_kind_of_an_invoice_finds_its_quote_by_id_under_the_policy(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $quote = $this->postJson('/api/quotes', ['lines' => []])->assertCreated()->json('id');
        DB::statement("insert into quotes select (jsonb_populate_record(original, jsonb_build_object('id', md5(n::text)::uuid, 'number', 'KOPIE-' || n))).* from quotes as original, generate_series(1, 3000) as n where original.id = ?", [$quote]);
        DB::statement('analyze quotes');
        $this->actAsRuntimeRole();

        $plan = implode("\n", array_map(static fn (object $row): string => implode('', array_map(strval(...), get_object_vars($row))), DB::select('explain select '.DocumentKind::sql('invoices').' from invoices')));

        // A subquery as the id may only filter behind the policy, so every invoice would read all quotes.
        $this->assertMatchesRegularExpression('/Index Cond: .*id = invoices\.quote_id/', $plan);
        $this->assertStringNotContainsString('Seq Scan on quotes', $plan);
    }

    public function test_every_connection_tells_postgresql_its_organisation_at_its_first_query(): void
    {
        $tenantId = app(Tenancy::class)->id();
        DB::select("select set_config('app.tenant_id', '', false)");
        $this->assertSame('', DB::scalar("select current_setting('app.tenant_id', true)"));

        // What happens on every new or re-established connection (web request, worker, lost connection).
        event(new ConnectionEstablished(DB::connection()));
        $this->assertSame($tenantId, DB::scalar("select current_setting('app.tenant_id', true)"));
    }

    public function test_a_new_connection_needs_one_statement_to_set_its_organisation(): void
    {
        config(['database.connections.rls_new' => config('database.connections.pgsql')]);
        $connection = DB::connection('rls_new');
        try {
            $connection->enableQueryLog();
            $connection->select('select 1');
            $connection->select('select 2');
            $queries = array_column($connection->getQueryLog(), 'query');
            $this->assertCount(3, $queries);
            $this->assertStringContainsString("set_config('app.tenant_id'", $queries[0]);
            $this->assertSame(['select 1', 'select 2'], array_slice($queries, 1));
            $this->assertSame(
                $connection->scalar('select id::text from tenants order by created_at limit 1'),
                $connection->scalar("select current_setting('app.tenant_id', true)"),
            );
        } finally {
            DB::purge('rls_new');
        }
    }

    public function test_the_query_repeated_after_a_lost_connection_has_the_organisation(): void
    {
        // Melding: TAK-0394. Laravel repeats the failed query itself, without the hook that sets the organisation.
        config(['database.connections.rls_lost' => config('database.connections.pgsql')]);
        $connection = DB::connection('rls_lost');
        try {
            $before = $connection->scalar("select current_setting('app.tenant_id', true)");
            $this->assertIsString($before);
            $this->assertNotSame('', $before);
            DB::select('select pg_terminate_backend(?)', [$connection->scalar('select pg_backend_pid()')]);

            $this->assertSame($before, $connection->scalar("select current_setting('app.tenant_id', true)"));
        } finally {
            DB::purge('rls_lost');
        }
    }

    public function test_a_database_without_the_table_tenants_still_works_and_is_tried_again(): void
    {
        // An empty schema, as at the very first migrate: outside and inside a transaction no query may fail.
        $config = config('database.connections.pgsql');
        $this->assertIsArray($config);
        config(['database.connections.rls_empty' => [...$config, 'search_path' => 'pg_temp']]);
        $connection = DB::connection('rls_empty');
        try {
            $this->assertSame(1, $connection->scalar('select 1'));
            $this->assertSame(2, $connection->transaction(fn (): mixed => $connection->scalar('select 2')));

            $id = (string) Str::uuid();
            $connection->statement('create temporary table tenants (id uuid, created_at timestamptz)');
            $this->assertEmpty($connection->scalar("select current_setting('app.tenant_id', true)"));
            $connection->statement('insert into tenants values (?, now())', [$id]);
            $this->assertSame($id, $connection->scalar("select current_setting('app.tenant_id', true)"));
        } finally {
            DB::purge('rls_empty');
        }
    }

    public function test_a_rollback_that_undid_the_setting_sets_it_again(): void
    {
        $tenantId = app(Tenancy::class)->id();
        DB::select("select set_config('app.tenant_id', '', false)");
        event(new ConnectionEstablished(DB::connection()));
        try {
            DB::transaction(function (): void {
                // The first query inside the transaction sets the organisation; the rollback undoes that in PostgreSQL.
                DB::scalar('select 1');
                throw new \RuntimeException('stop');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame($tenantId, DB::scalar("select current_setting('app.tenant_id', true)"));
    }

    /** Switches this transaction to a role like `app`: rights on the rows, nothing more. */
    private function actAsRuntimeRole(): void
    {
        $role = 'rls_probe_'.Str::lower(Str::random(8));
        $schema = DB::scalar('select current_schema()');
        $this->assertIsString($schema);
        DB::statement("create role {$role} nologin nosuperuser nobypassrls noinherit");
        DB::statement("grant usage on schema \"{$schema}\" to {$role}");
        DB::statement("grant select, insert, update, delete on all tables in schema \"{$schema}\" to {$role}");
        DB::statement("set local role {$role}");
    }
}
