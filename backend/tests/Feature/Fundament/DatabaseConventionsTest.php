<?php

namespace Tests\Feature\Fundament;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Guards the data rules from CLAUDE.md so they cannot drift silently:
 * PostgreSQL everywhere, uuid primary keys and timestamptz instead of timestamp without time zone.
 */
final class DatabaseConventionsTest extends TestCase
{
    use RefreshDatabase;

    /** Laravel's own framework tables, which keep Laravel's column types. */
    private const FRAMEWORK_TABLES = [
        'migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
        'password_reset_tokens', 'invitation_tokens', 'sessions',
    ];

    public function test_tests_run_on_postgresql(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());
    }

    public function test_no_timestamp_without_time_zone_columns(): void
    {
        $columns = $this->strings(
            "select table_name || '.' || column_name as value from information_schema.columns
             where table_schema = current_schema() and data_type = 'timestamp without time zone'"
        );

        $this->assertSame([], $columns);
    }

    public function test_domain_tables_use_uuid_primary_keys(): void
    {
        $frameworkTables = "'".implode("','", self::FRAMEWORK_TABLES)."'";

        $violations = $this->strings(
            "select tc.table_name || ' (' || c.data_type || ')' as value
             from information_schema.table_constraints tc
             join information_schema.key_column_usage k
               on k.constraint_name = tc.constraint_name and k.table_schema = tc.table_schema
             join information_schema.columns c
               on c.table_schema = k.table_schema and c.table_name = k.table_name and c.column_name = k.column_name
             where tc.table_schema = current_schema() and tc.constraint_type = 'PRIMARY KEY'
               and c.data_type <> 'uuid' and tc.table_name not in ({$frameworkTables})"
        );

        $this->assertSame([], $violations);
    }

    /**
     * Runs a query that returns one text column named "value".
     *
     * @return list<string>
     */
    private function strings(string $sql): array
    {
        $values = [];
        foreach (DB::select($sql) as $row) {
            $value = is_object($row) ? get_object_vars($row)['value'] ?? null : null;
            $this->assertIsString($value);
            $values[] = $value;
        }

        return $values;
    }
}
