<?php

namespace Tests\Feature\Domains\StartData;

use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingType;
use App\Domains\StartData\StartDataTables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Guards the lists of StartDataTables: a new table or setting is either copied to a new Hub or left behind on purpose
 * (Melding: TAK-0625).
 */
final class StartDataTablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_table_is_copied_or_left_behind(): void
    {
        $tables = DB::table('information_schema.columns')->whereRaw('table_schema = current_schema()')->where('column_name', 'tenant_id')->orderBy('table_name')->pluck('table_name')->all();
        $listed = [...array_keys(StartDataTables::COPY), ...StartDataTables::MERGED, ...StartDataTables::LEAVE];
        sort($listed);
        sort($tables);

        $this->assertSame($tables, $listed, 'A table is missing in StartDataTables, or in it twice: decide whether a new production Hub takes it over.');
    }

    public function test_every_setting_is_copied_or_left_behind(): void
    {
        $known = array_values(array_filter(array_keys(SettingsRegistry::all()), static fn (string $key): bool => ! str_ends_with($key, 'Import')));
        $listed = [...StartDataTables::SETTINGS, ...StartDataTables::LEFT_SETTINGS];
        sort($listed);
        sort($known);

        $this->assertSame($known, $listed, 'A setting is missing in StartDataTables, or in it twice: decide whether a new production Hub takes it over.');
    }

    public function test_no_secret_setting_is_copied(): void
    {
        foreach (StartDataTables::SETTINGS as $key) {
            $this->assertNotSame(SettingType::Secret, SettingsRegistry::definition($key)->type, $key);
        }
    }

    public function test_what_points_at_something_that_stays_behind_is_cleared(): void
    {
        $order = array_flip(array_keys(StartDataTables::COPY));
        $keys = DB::select(<<<'SQL'
            select t.relname as "table", a.attname as "column", f.relname as target
            from pg_constraint c
            join pg_class t on t.oid = c.conrelid join pg_class f on f.oid = c.confrelid
            join pg_attribute a on a.attrelid = t.oid and a.attnum = any (c.conkey)
            where c.contype = 'f' and a.attname <> 'tenant_id' and t.relnamespace = current_schema()::regnamespace
            SQL);
        foreach ($keys as $key) {
            $this->assertIsObject($key);
            ['table' => $table, 'column' => $column, 'target' => $target] = get_object_vars($key);
            $this->assertIsString($table);
            $rules = StartDataTables::COPY[$table] ?? null;
            if ($rules === null || in_array($column, $rules['clear'] ?? [], true)) {
                continue;
            }
            $this->assertIsString($column);
            $this->assertIsString($target);
            $this->assertArrayHasKey($target, $order, "{$table}.{$column} points at {$target}, which stays behind: put the column in `clear`.");
            if ($target === $table) {
                $this->assertTrue(isset($rules['order']) || ($rules['late'] ?? null) === $column, "{$table}.{$column} points at its own table: give it `order` or `late`.");
            } else {
                $this->assertLessThan($order[$table], $order[$target], "{$target} must come before {$table}.");
            }
        }
    }
}
