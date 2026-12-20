<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Row-level security per organisation (ADR 0162, Melding: TAK-0306): every table with tenant_id gets the policy
 * `tenant_isolation`, so the runtime role `app` (no owner, no BYPASSRLS) only reads and writes rows of the
 * organisation its connection set in `app.tenant_id` (TenantDatabaseSession). Without that setting it sees nothing.
 *
 * ENABLE without FORCE: the owner `app_migrate` (migrations, restores) and `postgres` (dumps) stay outside the policy;
 * `app` never owns a table, so FORCE would add nothing for it. A new table with tenant_id enables the same policy in
 * its own migration (TenantColumnTest fails otherwise).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (self::tenantTables() as $table) {
            DB::statement(sprintf('ALTER TABLE %s ENABLE ROW LEVEL SECURITY', self::quoted($table)));
            DB::statement(sprintf('DROP POLICY IF EXISTS tenant_isolation ON %s', self::quoted($table)));
            DB::statement(sprintf(
                "CREATE POLICY tenant_isolation ON %s USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)",
                self::quoted($table),
            ));
        }
    }

    public function down(): void
    {
        foreach (self::tenantTables() as $table) {
            DB::statement(sprintf('DROP POLICY IF EXISTS tenant_isolation ON %s', self::quoted($table)));
            DB::statement(sprintf('ALTER TABLE %s DISABLE ROW LEVEL SECURITY', self::quoted($table)));
        }
    }

    /**
     * The ordinary tables of the current schema with a column tenant_id.
     *
     * @return list<string>
     */
    private static function tenantTables(): array
    {
        $rows = DB::select(
            "select c.relname as name from pg_class c
             join pg_namespace n on n.oid = c.relnamespace
             join pg_attribute a on a.attrelid = c.oid and a.attname = 'tenant_id' and not a.attisdropped
             where n.nspname = current_schema() and c.relkind = 'r'
             order by c.relname"
        );

        $names = [];
        foreach ($rows as $row) {
            $name = is_object($row) ? (get_object_vars($row)['name'] ?? null) : null;
            if (is_string($name)) {
                $names[] = $name;
            }
        }

        return $names;
    }

    private static function quoted(string $table): string
    {
        return '"'.str_replace('"', '""', $table).'"';
    }
};
