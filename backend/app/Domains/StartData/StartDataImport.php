<?php

namespace App\Domains\StartData;

use App\Domains\Audit\AuditLog;
use App\Domains\Settings\Modules;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/**
 * Reads what StartDataExport wrote into a Hub that is still empty, all or nothing. Refuses a Hub that has articles,
 * customers or documents, so it can never overwrite work. Afterwards the module Webshop is off: the new shop is
 * tried out on the test stand.
 */
final class StartDataImport
{
    /** A Hub with a row in one of these is in use. */
    private const array IN_USE = ['articles', 'suppliers', 'customers', 'debtors', 'quotes', 'invoices', 'web_orders', 'work_orders', 'plans', 'purchase_orders', 'stock_movements', 'inquiries', 'service_requests'];

    private const int ROWS_PER_INSERT = 200;

    public function __construct(private readonly Tenancy $tenancy, private readonly Modules $modules, private readonly AuditLog $audit) {}

    /**
     * @param  iterable<string>  $lines
     * @return array<string, int> the number of rows per table
     */
    public function read(iterable $lines): array
    {
        return DB::transaction(function () use ($lines): array {
            DB::statement('select pg_advisory_xact_lock(hashtext(?))', ['startgegevens:inlezen']);
            foreach (self::IN_USE as $table) {
                if (DB::table($table)->where('tenant_id', $this->tenancy->id())->exists()) {
                    throw new StartDataRefused("Deze Hub is al in gebruik (er staat iets in {$table}); er is niets ingelezen.");
                }
            }
            $counts = $this->rows($lines);
            $this->modules->update(['webshop' => false]);
            $this->audit->record('start_data.imported', null, ['articles' => $counts['articles'] ?? 0, 'suppliers' => $counts['suppliers'] ?? 0]);

            return $counts;
        });
    }

    /**
     * @param  iterable<string>  $lines
     * @return array<string, int>
     */
    private function rows(iterable $lines): array
    {
        $head = null;
        $expected = null;
        $counts = [];
        /** @var list<stdClass> $waiting */
        $waiting = [];
        $current = '';
        /** @var list<array{table: string, id: string, column: string, value: string}> $late */
        $late = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $entry = json_decode($line, false, 512, JSON_THROW_ON_ERROR);
            if (! $entry instanceof stdClass || $expected !== null) {
                throw new StartDataRefused('De startgegevens zijn beschadigd; er is niets ingelezen.');
            }
            if ($head === null) {
                $head = $this->checkedHead($entry);
                // What a new Hub made itself (the default price settings): also gone when the other Hub has none. Children first.
                foreach (array_reverse(array_keys(StartDataTables::COPY)) as $made) {
                    DB::table($made)->where('tenant_id', $this->tenancy->id())->delete();
                }

                continue;
            }
            if (isset($entry->counts)) {
                $expected = (array) $entry->counts;

                continue;
            }
            $table = $entry->table ?? null;
            $row = $entry->row ?? null;
            if (! is_string($table) || ! $row instanceof stdClass || (! isset(StartDataTables::COPY[$table]) && ! in_array($table, StartDataTables::MERGED, true))) {
                throw new StartDataRefused('De startgegevens bevatten iets onbekends; er is niets ingelezen.');
            }
            if ($table !== $current) {
                $this->insert($current, $waiting);
                $waiting = [];
                $current = $table;
            }
            $counts[$table] = ($counts[$table] ?? 0) + 1;
            if ($table === 'roles') {
                $this->role($row);
            } elseif ($table === 'settings') {
                $this->setting($row);
            } else {
                $rules = StartDataTables::COPY[$table];
                $row->tenant_id = $this->tenancy->id();
                foreach ($rules['sealed'] ?? [] as $column) {
                    $row->{$column} = is_string($row->{$column}) ? Crypt::encryptString((string) base64_decode($row->{$column}, true)) : null;
                }
                $column = $rules['late'] ?? null;
                if ($column !== null && is_string($row->{$column}) && is_string($row->id)) {
                    $late[] = ['table' => $table, 'id' => $row->id, 'column' => $column, 'value' => $row->{$column}];
                    $row->{$column} = null;
                }
                $waiting[] = $row;
                if (count($waiting) >= (isset($rules['sealed']) ? 1 : self::ROWS_PER_INSERT)) {
                    $this->insert($table, $waiting);
                    $waiting = [];
                }
            }
        }
        $this->insert($current, $waiting);
        foreach ($late as ['table' => $table, 'id' => $id, 'column' => $column, 'value' => $value]) {
            DB::table($table)->where('tenant_id', $this->tenancy->id())->where('id', $id)->update([$column => $value]);
        }
        // The tail is missing when the other side stopped halfway.
        if ($expected === null || array_filter($expected) != $counts) {
            throw new StartDataRefused('De startgegevens zijn niet compleet; er is niets ingelezen.');
        }

        return $counts;
    }

    private function checkedHead(stdClass $head): stdClass
    {
        if (($head->format ?? null) !== StartDataExport::FORMAT) {
            throw new StartDataRefused('Dit zijn geen startgegevens van een Hub; er is niets ingelezen.');
        }
        if (($head->migration ?? null) !== StartDataExport::lastMigration()) {
            throw new StartDataRefused('De twee Hubs hebben niet dezelfde versie. Werk ze allebei bij en probeer het opnieuw; er is niets ingelezen.');
        }

        return $head;
    }

    /**
     * PostgreSQL reads every column itself, so amounts, dates and JSON arrive as they were.
     *
     * @param  list<stdClass>  $rows
     */
    private function insert(string $table, array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $json = json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        DB::statement("insert into {$table} select * from jsonb_populate_recordset(null::{$table}, ?::jsonb)", [$json]);
    }

    /** The fixed roles are there already and keep their id; one the organisation made is added. */
    private function role(stdClass $row): void
    {
        $values = ['name' => $row->name, 'description' => $row->description, 'kind' => $row->kind, 'rights' => json_encode($row->rights, JSON_THROW_ON_ERROR), 'updated_at' => now()];
        if (DB::table('roles')->where('tenant_id', $this->tenancy->id())->where('key', $row->key)->update($values) === 0) {
            DB::table('roles')->insert([...$values, 'id' => Str::uuid7()->toString(), 'tenant_id' => $this->tenancy->id(), 'key' => $row->key, 'created_at' => now()]);
        }
    }

    private function setting(stdClass $row): void
    {
        if (! in_array($row->key ?? null, StartDataTables::SETTINGS, true)) {
            throw new StartDataRefused('De startgegevens bevatten een instelling die niet meegaat; er is niets ingelezen.');
        }
        DB::table('settings')->where('tenant_id', $this->tenancy->id())->where('key', $row->key)->delete();
        DB::table('settings')->insert([
            'id' => Str::uuid7()->toString(), 'tenant_id' => $this->tenancy->id(), 'key' => $row->key,
            'value' => json_encode($row->value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
