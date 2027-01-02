<?php

namespace App\Domains\StartData;

use App\Support\Tenancy\Tenancy;
use Generator;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use stdClass;

/**
 * Reads the rows of a table as they travel to another Hub: without the organisation, with the columns of StartDataTables
 * cleared, set or decrypted.
 *
 * @phpstan-import-type StartTable from StartDataTables
 */
final class StartDataRows
{
    private const int ROWS_PER_QUERY = 200;

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * @param  StartTable  $rules
     * @return Generator<int, stdClass>
     */
    public function of(string $table, array $rules): Generator
    {
        $sealed = $rules['sealed'] ?? [];
        $ids = DB::table($table)->where('tenant_id', $this->tenancy->id())->orderByRaw($rules['order'] ?? 'id')->orderBy('id')->pluck('id');
        // Files one by one: a page of large pictures does not fit in memory.
        foreach ($ids->chunk($sealed === [] ? self::ROWS_PER_QUERY : 1) as $chunk) {
            $found = [];
            foreach (DB::table($table, 't')->where('tenant_id', $this->tenancy->id())->whereIn('id', $chunk->all())->selectRaw('t.id::text as id, to_jsonb(t.*)::text as row')->get() as $record) {
                $found[is_string($record->id) ? $record->id : ''] = $record->row;
            }
            foreach ($chunk as $id) {
                $text = is_string($id) ? $found[$id] ?? null : null;
                $row = is_string($text) ? json_decode($text, false, 512, JSON_THROW_ON_ERROR) : null;
                if (! $row instanceof stdClass) {
                    throw new RuntimeException("A row of {$table} could not be read.");
                }
                unset($row->tenant_id);
                foreach ($rules['clear'] ?? [] as $column) {
                    $row->{$column} = null;
                }
                foreach ($rules['set'] ?? [] as $column => $value) {
                    $row->{$column} = $value;
                }
                foreach ($sealed as $column) {
                    $row->{$column} = is_string($row->{$column}) ? base64_encode(Crypt::decryptString($row->{$column})) : null;
                }
                yield $row;
            }
        }
    }

    /**
     * The row as it is stored here: of this organisation, files encrypted with the key of this Hub.
     *
     * @param  StartTable  $rules
     */
    public function received(stdClass $row, array $rules): stdClass
    {
        $row->tenant_id = $this->tenancy->id();
        foreach ($rules['sealed'] ?? [] as $column) {
            $row->{$column} = is_string($row->{$column}) ? Crypt::encryptString((string) base64_decode($row->{$column}, true)) : null;
        }

        return $row;
    }

    /** @param  array<array-key, mixed>|stdClass  $value */
    public static function json(array|stdClass $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }
}
