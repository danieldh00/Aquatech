<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\QueryException;
use stdClass;
use Throwable;
use WeakMap;

/**
 * Tells PostgreSQL which organisation a database connection works for (ADR 0162, Melding: TAK-0306): the session
 * setting `app.tenant_id`, which the row-level security policy `tenant_isolation` on every table with tenant_id
 * compares with. The runtime role `app` owns no table and has no BYPASSRLS, so without this setting it sees no domain
 * rows at all; the owner `app_migrate` (migrations, restores) and `postgres` (dumps) are not subject to the policy.
 *
 * Set just before the first query of a connection, never when it is only created: a command that never queries
 * (config:cache, route:cache in the image build) does not connect. Set again after a reconnect, and after a
 * rollback that undid it (PostgreSQL rolls a SET inside a transaction back with it). While the table `tenants` does
 * not exist yet or is empty (a fresh migrate, run by the owner) no organisation is set, and it is tried again at the
 * next query.
 *
 * One statement finds the organisation and sets it, because every web request opens a new connection (Melding:
 * TAK-0337). Only inside a transaction the table is looked up first: there a query on a missing table would break
 * the migration that is running.
 */
final class TenantDatabaseSession
{
    /** SQLSTATE of a query on a table that does not exist. */
    private const string UNDEFINED_TABLE = '42P01';

    /** @var WeakMap<Connection, stdClass>|null per connection: pending (bool), level (transaction level of the set) */
    private static ?WeakMap $states = null;

    /** A new or re-established connection: register the hook once and set the organisation at the next query, or right away after a reconnect. */
    public function established(ConnectionEstablished $event): void
    {
        $connection = $event->connection;
        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }
        $states = self::$states ??= new WeakMap;
        if (! isset($states[$connection])) {
            $states[$connection] = (object) ['pending' => true, 'level' => 0];
            $connection->beforeExecuting(static function (string $query, array $bindings, Connection $connection): void {
                self::apply($connection);
            });

            return;
        }
        // A reconnect: Laravel repeats the query that failed without calling beforeExecuting again, so waiting for the
        // next query would run this one without the organisation (Melding: TAK-0394).
        $states[$connection]->pending = true;
        self::apply($connection);
    }

    /** A rollback to below the level where the setting was made undid it: set it again at the next query. */
    public function rolledBack(TransactionRolledBack $event): void
    {
        $state = self::$states[$event->connection] ?? null;
        if ($state !== null && ! $state->pending && $event->connection->transactionLevel() < $state->level) {
            $state->pending = true;
        }
    }

    private static function apply(Connection $connection): void
    {
        $state = self::$states[$connection] ?? null;
        if ($state === null || ! $state->pending) {
            return;
        }
        // Before the queries below, which pass through this hook too.
        $state->pending = false;
        try {
            if (self::setTenant($connection)) {
                $state->level = $connection->transactionLevel();
            } else {
                $state->pending = true;
            }
        } catch (Throwable $error) {
            $state->pending = true;

            throw $error;
        }
    }

    /**
     * Sets the organisation (ADR 0011: the oldest row of `tenants`, as Tenancy). False while there is none yet.
     */
    private static function setTenant(Connection $connection): bool
    {
        if ($connection->transactionLevel() > 0 && $connection->scalar("select to_regclass('tenants') is not null") !== true) {
            return false;
        }
        try {
            $row = $connection->select("select set_config('app.tenant_id', (select id::text from tenants order by created_at limit 1), false) as id")[0] ?? null;
        } catch (QueryException $error) {
            if ($error->getCode() === self::UNDEFINED_TABLE) {
                return false;
            }

            throw $error;
        }

        return $row instanceof stdClass && is_string($row->id) && $row->id !== '';
    }
}
