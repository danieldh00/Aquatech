<?php

namespace App\Domains\TestData;

use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Removes the test data set (ADR 0167) together with everything that was made on top of it while testing: returns,
 * shipments, refunds, credit invoices, stock movements, reservations, order changes. It walks the foreign keys of the
 * database instead of a hand-kept list, so a table added later is covered too. Only keys that would block the delete
 * (NO ACTION / RESTRICT) are followed; CASCADE and SET NULL are left to PostgreSQL. A row behind a blocking key goes
 * too, also when it was not made from test data (for example a real order line on a TEST- article): on the development
 * environment that is the intended trade-off, and `remove()` reports per table what went. Users and the organisation are
 * never roots, so accounts stay as they are.
 */
final class TestDataReset
{
    /** @var array<string, true> table:id already handled, against cycles */
    private array $seen = [];

    /** @var array<string, int> rows removed per table in the current run */
    private array $removed = [];

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * @return array<string, int> rows removed per table (including dependants)
     */
    public function remove(): array
    {
        $this->seen = [];
        $this->removed = [];
        $tenantId = $this->tenancy->id();

        return DB::transaction(function () use ($tenantId): array {
            $orders = $this->ids('web_orders', 'number', 'TEST-W-%');
            // Invoices have no foreign key to returns (migration 0411), so credit invoices of test returns are roots too.
            $invoiceIds = self::idList(DB::table('invoices')->where('tenant_id', $tenantId)
                ->where(static function (Builder $query) use ($orders, $tenantId): void {
                    $query->where('reference', TestDataSet::INVOICE_REFERENCE)->orWhere('number', 'like', 'TEST-F-%')->orWhereIn('web_order_id', $orders)
                        ->orWhereIn('web_return_id', DB::table('web_returns')->where('tenant_id', $tenantId)->whereIn('web_order_id', $orders)->select('id'));
                }));

            $roots = [
                'invoices' => $invoiceIds,
                'web_orders' => $orders,
                'quotes' => $this->ids('quotes', 'number', 'TEST-O-%'),
                'work_orders' => $this->ids('work_orders', 'number', 'TEST-WO-%'),
                'articles' => self::idList(DB::table('articles')->where('tenant_id', $tenantId)->whereIn('code', [...array_keys(TestDataSet::ARTICLES), TestDataSet::COMPOSED_CODE])),
                'suppliers' => self::idList(DB::table('suppliers')->where('tenant_id', $tenantId)->where('code', TestDataSet::SUPPLIER_CODE)),
                'customers' => self::idList(DB::table('customers')->where('tenant_id', $tenantId)->whereIn('email', array_keys(TestDataSet::CUSTOMERS))),
            ];
            foreach ($roots as $table => $ids) {
                $this->delete($table, $ids);
            }
            ksort($this->removed);

            return array_filter($this->removed);
        });
    }

    /** @return list<string> */
    private function ids(string $table, string $column, string $pattern): array
    {
        return self::idList(DB::table($table)->where('tenant_id', $this->tenancy->id())->where($column, 'like', $pattern));
    }

    /** @return list<string> the ids the query finds */
    private static function idList(Builder $query): array
    {
        return array_values(array_filter($query->pluck('id')->all(), 'is_string'));
    }

    /**
     * Deletes rows of a table by id after their blocking dependants.
     *
     * @param  list<string>  $ids
     */
    private function delete(string $table, array $ids): void
    {
        $ids = array_values(array_filter($ids, fn (string $id): bool => ! isset($this->seen[$table.':'.$id])));
        if ($ids === []) {
            return;
        }
        foreach ($ids as $id) {
            $this->seen[$table.':'.$id] = true;
        }

        foreach ($this->blockingReferences($table) as $reference) {
            $query = DB::table($reference->tbl)->whereIn($reference->col, $ids);
            if ($reference->has_tenant) {
                $query->where('tenant_id', $this->tenancy->id());
            }
            if ($reference->has_id) {
                $this->delete($reference->tbl, self::idList($query));
            } else {
                $this->count($reference->tbl, $query->delete());
            }
        }

        $this->count($table, DB::table($table)->where('tenant_id', $this->tenancy->id())->whereIn('id', $ids)->delete());
    }

    private function count(string $table, int $rows): void
    {
        $this->removed[$table] = ($this->removed[$table] ?? 0) + $rows;
    }

    /**
     * Single-column foreign keys to `$table`.id in the current schema that block a delete (NO ACTION or RESTRICT).
     *
     * @return list<object{tbl: string, col: string, has_id: bool, has_tenant: bool}>
     */
    private function blockingReferences(string $table): array
    {
        /** @var list<object{tbl: string, col: string, has_id: bool, has_tenant: bool}> $rows */
        $rows = DB::select(<<<'SQL'
            SELECT src.relname AS tbl, att.attname AS col,
                   EXISTS (SELECT 1 FROM pg_attribute a WHERE a.attrelid = src.oid AND a.attname = 'id' AND NOT a.attisdropped) AS has_id,
                   EXISTS (SELECT 1 FROM pg_attribute a WHERE a.attrelid = src.oid AND a.attname = 'tenant_id' AND NOT a.attisdropped) AS has_tenant
            FROM pg_constraint con
            JOIN pg_class src ON src.oid = con.conrelid
            JOIN pg_class dst ON dst.oid = con.confrelid
            JOIN pg_namespace ns ON ns.oid = dst.relnamespace
            JOIN pg_attribute att ON att.attrelid = con.conrelid AND att.attnum = con.conkey[1]
            WHERE con.contype = 'f' AND cardinality(con.conkey) = 1 AND con.confdeltype IN ('a', 'r')
              AND dst.relname = ? AND ns.nspname = current_schema()
            ORDER BY src.relname, att.attname
            SQL, [$table]);

        return $rows;
    }
}
