<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\TransactionRolledBack;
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
 * not exist yet or is empty (a fresh migrate, run by the owner) nothing is set, and it is tried again at the next
 * query, without a query that could fail inside a migration's transaction.
 */
final class TenantDatabaseSession
{
    /** @var WeakMap<Connection, stdClass>|null per connection: pending (bool), level (transaction level of the set) */
    private static ?WeakMap $states = null;

    /** A new or re-established connection: register the hook once and set the organisation at the next query. */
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
        }
        $states[$connection]->pending = true;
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
            $tenantId = self::tenantId($connection);
            if ($tenantId === null) {
                $state->pending = true;

                return;
            }
            $connection->select("select set_config('app.tenant_id', ?, false)", [$tenantId]);
            $state->level = $connection->transactionLevel();
        } catch (Throwable $error) {
            $state->pending = true;

            throw $error;
        }
    }

    /** The organisation (ADR 0011: the oldest row of `tenants`, as Tenancy), or null before it exists. */
    private static function tenantId(Connection $connection): ?string
    {
        if ($connection->scalar("select to_regclass('tenants') is not null") !== true) {
            return null;
        }
        $id = $connection->scalar('select id from tenants order by created_at limit 1');

        return is_string($id) ? $id : null;
    }
}
