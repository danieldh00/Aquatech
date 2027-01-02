<?php

namespace App\Domains\StartData;

use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Writes the start data of this Hub (StartDataTables) as one JSON object per line: a head, the rows and a tail with the
 * numbers. Encrypted files are written decrypted, because the new Hub has a key of its own; the output therefore only goes
 * straight into `startgegevens:inlezen` (servertaak 0030), never to a file. Reads only.
 *
 * @phpstan-import-type StartTable from StartDataTables
 */
final class StartDataExport
{
    public const int FORMAT = 1;

    public function __construct(private readonly Tenancy $tenancy, private readonly StartDataRows $tableRows) {}

    /**
     * @param  callable(string): void  $write  gets every line, without its line end
     * @return array<string, int> the number of rows per table
     */
    public function write(callable $write): array
    {
        // The first query of a connection sets the organisation (TenantDatabaseSession); the isolation level must come before any other.
        DB::select('select 1');

        return DB::transaction(function () use ($write): array {
            // One moment for all tables, also while somebody works in this Hub. Not inside the transaction of a test.
            if (DB::transactionLevel() === 1) {
                DB::statement('set transaction isolation level repeatable read, read only');
            }
            $write(StartDataRows::json(['format' => self::FORMAT, 'migration' => self::lastMigration()]));
            $counts = [];
            foreach (StartDataTables::COPY as $table => $rules) {
                $counts[$table] = $this->table($table, $rules, $write);
            }
            $counts['roles'] = $this->rows('roles', DB::table('roles')->where('tenant_id', $this->tenancy->id())->orderBy('key')->get(['key', 'name', 'description', 'kind', 'rights'])->all(), $write);
            // Text and not the model: a value with something encrypted in it never leaves this Hub, whatever its name.
            $counts['settings'] = $this->rows('settings', DB::table('settings')->where('tenant_id', $this->tenancy->id())->whereIn('key', StartDataTables::SETTINGS)
                ->whereRaw("value::text not like '%eyJpdiI6%'")->orderBy('key')->get(['key', 'value'])->all(), $write);
            $write(StartDataRows::json(['counts' => $counts]));

            return $counts;
        });
    }

    /** The newest migration: both Hubs must have the same tables. */
    public static function lastMigration(): string
    {
        $name = DB::table('migrations')->max('migration');

        return is_string($name) ? $name : '';
    }

    /**
     * @param  StartTable  $rules
     * @param  callable(string): void  $write
     */
    private function table(string $table, array $rules, callable $write): int
    {
        $count = 0;
        foreach ($this->tableRows->of($table, $rules) as $row) {
            $write(StartDataRows::json(['table' => $table, 'row' => $row]));
            $count++;
        }

        return $count;
    }

    /**
     * @param  array<array-key, stdClass>  $rows
     * @param  callable(string): void  $write
     */
    private function rows(string $table, array $rows, callable $write): int
    {
        foreach ($rows as $row) {
            foreach (['rights', 'value'] as $column) {
                if (is_string($row->{$column} ?? null)) {
                    $row->{$column} = json_decode($row->{$column}, false, 512, JSON_THROW_ON_ERROR);
                }
            }
            $write(StartDataRows::json(['table' => $table, 'row' => $row]));
        }

        return count($rows);
    }
}
