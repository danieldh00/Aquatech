<?php

namespace App\Domains\StartData;

use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The article data that a Hub in use takes over from another Hub, by id: the tables a new Hub is filled with, without the
 * ones that belong to quotes. Roles and settings stay as they are in the Hub that receives.
 *
 * @phpstan-import-type StartTable from StartDataTables
 */
final class ArticleDataTables
{
    private const array NOT_ARTICLE_DATA = ['quote_terms_files'];

    /**
     * Columns with a unique value, per table that other rows point at. Such a row cannot be deleted and added again, so a code
     * that moves from one article to another needs the first one to let go of it: `null` empties the column, `id` puts the id in it.
     *
     * @var array<string, array<string, 'id'|'short'|'null'|'empty'|'false'>>
     */
    public const array LET_GO = [
        'item_categories' => ['name' => 'id'],
        'main_groups' => ['code' => 'short'],
        'sub_groups' => ['code' => 'short'],
        'price_groups' => ['name' => 'id'],
        'spec_attributes' => ['name' => 'id'],
        'delivery_locations' => ['name' => 'id', 'is_default' => 'false'],
        'suppliers' => ['name' => 'id'],
        'articles' => ['code' => 'id', 'ean' => 'null', 'manufacturer_code' => 'empty'],
        'article_packagings' => ['code' => 'id', 'ean' => 'null'],
        'article_suppliers' => ['preferred' => 'false'],
    ];

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * @return array<string, StartTable>
     */
    public static function all(): array
    {
        return array_diff_key(StartDataTables::COPY, array_flip(self::NOT_ARTICLE_DATA));
    }

    /**
     * A fingerprint of every row, the same in both Hubs when the row is the same. Left out: when it was written, by whom, and
     * what differs on purpose. Of an encrypted file its length counts, next to the hash of the content that is in the row.
     *
     * @param  StartTable  $rules
     * @return array<string, string> by id
     */
    public function fingerprints(string $table, array $rules): array
    {
        $sealed = $rules['sealed'] ?? [];
        $leftOut = ['tenant_id', 'created_at', 'updated_at', ...($rules['clear'] ?? []), ...array_keys($rules['set'] ?? [])];
        $columns = array_map(
            static fn (string $column): string => in_array($column, $sealed, true) ? "length(\"{$column}\") as \"{$column}\"" : "\"{$column}\"",
            array_values(array_diff(Schema::getColumnListing($table), $leftOut)),
        );
        sort($columns);
        $found = [];
        foreach (DB::select('select t.id::text as id, md5(to_jsonb(t.*)::text) as print from (select '.implode(', ', $columns)." from \"{$table}\" where tenant_id = ?) t", [$this->tenancy->id()]) as $row) {
            /** @var object{id: string, print: string} $row */
            $found[$row->id] = $row->print;
        }

        return $found;
    }

    /**
     * The foreign keys that point at one of these tables from a table that stays as it is.
     *
     * @return list<object{source: string, source_column: string, target: string}>
     */
    public static function pointersFromOutside(): array
    {
        return array_values(array_filter(self::pointers(), static fn (object $key): bool => isset(self::all()[$key->target]) && ! isset(self::all()[$key->source])));
    }

    /**
     * The tables no row of any table points at: a changed row is deleted and added again.
     *
     * @return list<string>
     */
    public static function loose(): array
    {
        return array_values(array_diff(array_keys(self::all()), array_map(static fn (object $key): string => $key->target, self::pointers())));
    }

    /**
     * @return list<object{source: string, source_column: string, target: string}>
     */
    private static function pointers(): array
    {
        /** @var list<object{source: string, source_column: string, target: string}> $keys */
        $keys = DB::select(<<<'SQL'
            select t.relname as source, a.attname as source_column, f.relname as target
            from pg_constraint c
            join pg_class t on t.oid = c.conrelid join pg_class f on f.oid = c.confrelid
            join pg_attribute a on a.attrelid = t.oid and a.attnum = any (c.conkey)
            where c.contype = 'f' and a.attname <> 'tenant_id' and t.relnamespace = current_schema()::regnamespace
            order by 1, 2
            SQL);

        return $keys;
    }
}
