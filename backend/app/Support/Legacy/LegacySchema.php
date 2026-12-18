<?php

namespace App\Support\Legacy;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Read access to the old app's schema on the same database (ADR 0012), for the import commands only.
 * Table names are qualified with the schema; the schema name comes from config and is checked, never from input.
 */
final class LegacySchema
{
    public function __construct(private readonly string $schema) {}

    public static function fromConfig(): self
    {
        $schema = config('database.legacy_schema');
        if (! is_string($schema) || preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $schema) !== 1) {
            throw new RuntimeException('LEGACY_DB_SCHEMA is not a valid schema name.');
        }

        return new self($schema);
    }

    /** A query on a table of the old app (`schema.table`; the query builder quotes both parts). */
    public function table(string $name): Builder
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $name) !== 1) {
            throw new RuntimeException("Invalid table name: {$name}");
        }

        // The old app's schema is read as a whole (one organisation, ADR 0011); the importers set tenant_id on what they write.
        return DB::table($this->schema.'.'.$name);
    }

    /** Whether the old schema and this table exist (a clean install has none). */
    public function has(string $name): bool
    {
        return DB::scalar('select to_regclass(?)::text', [$this->schema.'.'.$name]) !== null;
    }

    /** Whether this table of the old schema has this column (older installs lack the newest columns). */
    public function hasColumn(string $table, string $column): bool
    {
        return DB::table('information_schema.columns')
            ->where('table_schema', $this->schema)->where('table_name', $table)->where('column_name', $column)->exists();
    }

    /**
     * The organisation the old app worked in: the oldest live organisation without a parent, or the one with this slug.
     */
    public function mainTenantId(?string $slug = null): string
    {
        $query = $this->table('tenants');
        $id = $slug === null
            ? $query->where('environment', 'live')->whereNull('parent_id')->orderBy('created_at')->value('id')
            : $query->where('slug', $slug)->value('id');
        if (! is_string($id)) {
            throw new RuntimeException('Organisation not found in the old database.');
        }

        return $id;
    }
}
