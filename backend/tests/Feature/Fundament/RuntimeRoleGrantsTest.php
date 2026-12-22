<?php

namespace Tests\Feature\Fundament;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Migration 0654 (Melding: TAK-0349): after a restore that lost the default privileges, the runtime role `app` can use
 * the existing tables again and every table a later migration creates.
 */
final class RuntimeRoleGrantsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_runtime_role_gets_its_rights_back_on_existing_and_future_tables(): void
    {
        DB::statement("DO $$ BEGIN IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'app') THEN CREATE ROLE app NOLOGIN; END IF; END $$");
        // A schema as servertaak 0017 left it: owned by the migration role, no default privileges.
        $schema = 'grants_probe_'.Str::lower(Str::random(8));
        DB::statement("CREATE ROLE {$schema} NOLOGIN NOSUPERUSER NOINHERIT");
        DB::statement("CREATE SCHEMA {$schema} AUTHORIZATION {$schema}");
        DB::statement("SET LOCAL ROLE {$schema}");
        DB::statement("SET LOCAL search_path = {$schema}");
        DB::statement('CREATE TABLE customer_notes (id serial PRIMARY KEY)');
        DB::statement('CREATE TABLE audit_log (id integer)');
        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON audit_log TO app');
        $this->assertSame([], $this->rightsOfApp('customer_notes'));

        $migration = require database_path('migrations/0654_restore_runtime_role_grants.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up'));
        $migration->up();
        DB::statement('CREATE TABLE created_later (id serial PRIMARY KEY)');

        $rows = ['DELETE', 'INSERT', 'SELECT', 'UPDATE'];
        $sequence = ['SELECT', 'UPDATE', 'USAGE'];
        $this->assertSame($rows, $this->rightsOfApp('customer_notes'));
        $this->assertSame($sequence, $this->rightsOfApp('customer_notes_id_seq'));
        $this->assertSame($rows, $this->rightsOfApp('created_later'));
        $this->assertSame($sequence, $this->rightsOfApp('created_later_id_seq'));
        $this->assertSame(['INSERT', 'SELECT'], $this->rightsOfApp('audit_log'), 'The audit log stays append-only.');
    }

    /**
     * The rights granted to `app` itself (not via superuser, which `app` can be in a test database).
     *
     * @return list<mixed>
     */
    private function rightsOfApp(string $relation): array
    {
        return array_values(DB::table('pg_class')
            ->crossJoin(DB::raw('LATERAL aclexplode(relacl) AS acl'))
            ->whereRaw('pg_class.oid = to_regclass(?)', [$relation])
            ->whereRaw("acl.grantee = 'app'::regrole")
            ->orderBy('acl.privilege_type')
            ->pluck('acl.privilege_type')
            ->all());
    }
}
