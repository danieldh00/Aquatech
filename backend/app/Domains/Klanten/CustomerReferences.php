<?php

namespace App\Domains\Klanten;

use Illuminate\Support\Facades\DB;

/**
 * What hangs on a customer in the database, without Klanten knowing the other domains: every table with a foreign
 * key to `customers` is found in the catalogue. Documents (quotes, work orders, invoices, orders, requests, plans)
 * keep the customer (as does a Visma link of its debtor), so a customer that is referred to is never deleted. Debtors and sent reminders belong to the
 * customer itself and go with it.
 *
 * The queries filter on the customer ids only, not on tenant_id: the callers pass ids of customers of the current
 * organisation, and a uuid is unique over all organisations, so a row of another organisation never matches.
 */
final class CustomerReferences
{
    /** Tables that belong to the customer and are removed together with it. */
    private const array OWNED = ['debtors', 'season_reminders_sent'];

    /**
     * The ids (as keys) of these customers that a document or record of another domain refers to.
     *
     * @param  list<string>  $customerIds
     * @return array<string, true>
     */
    public function withDocuments(array $customerIds): array
    {
        $found = [];
        if ($customerIds === []) {
            return $found;
        }
        foreach ($this->references('customers') as [$table, $column]) {
            if (in_array($table, self::OWNED, true)) {
                continue;
            }
            foreach (DB::table($table)->whereIn($column, $customerIds)->distinct()->pluck($column) as $id) {
                if (is_string($id)) {
                    $found[$id] = true;
                }
            }
        }
        // A debtor that invoices or the bookkeeping link (Visma) refer to keeps its customer too.
        $debtorOwner = DB::table('debtors')->whereIn('customer_id', $customerIds)->pluck('customer_id', 'id');
        if ($debtorOwner->isNotEmpty()) {
            foreach ($this->references('debtors') as [$table, $column]) {
                foreach (DB::table($table)->whereIn($column, $debtorOwner->keys()->all())->distinct()->pluck($column) as $debtorId) {
                    $owner = is_string($debtorId) ? $debtorOwner->get($debtorId) : null;
                    if (is_string($owner)) {
                        $found[$owner] = true;
                    }
                }
            }
        }

        return $found;
    }

    /**
     * Removes what belongs to these customers alone (their debtor records and sent reminders).
     *
     * @param  list<string>  $customerIds
     */
    public function deleteOwned(array $customerIds): void
    {
        foreach ($this->references('customers') as [$table, $column]) {
            if (in_array($table, self::OWNED, true)) {
                DB::table($table)->whereIn($column, $customerIds)->delete();
            }
        }
    }

    /**
     * Every table and column with a foreign key to this table, from the catalogue.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function references(string $target): array
    {
        $rows = DB::select(
            'select cl.relname as table_name, att.attname as column_name from pg_constraint c '
            .'join pg_class cl on cl.oid = c.conrelid '
            .'join pg_attribute att on att.attrelid = c.conrelid and att.attnum = c.conkey[1] '
            ."where c.contype = 'f' and c.confrelid = to_regclass(?) and cardinality(c.conkey) = 1",
            [$target],
        );
        $references = [];
        foreach ($rows as $row) {
            if (! is_object($row)) {
                continue;
            }
            $values = get_object_vars($row);
            $table = $values['table_name'] ?? null;
            $column = $values['column_name'] ?? null;
            if (is_string($table) && is_string($column)) {
                $references[] = [$table, $column];
            }
        }

        return $references;
    }
}
