<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gives the runtime role `app` its rights back on every table, and on every table to come (Melding: TAK-0349).
 *
 * ops/docker/db/10-roles.sh sets default privileges, so `app` can use whatever a migration creates. Servertaak 0017
 * dropped the schema and with it those defaults; the next new table (customer_notes, 0652) was then unreadable for the
 * app and /api/me answered 500. Same rights as 10-roles.sh, so nothing changes on a server where they were never lost.
 * The audit log stays append-only (0006). Skipped where the role does not exist or runs the migrations itself (tests, local).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            DO $$
            DECLARE
                object record;
            BEGIN
                IF current_user = 'app' OR NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'app') THEN
                    RETURN;
                END IF;

                EXECUTE format('ALTER DEFAULT PRIVILEGES IN SCHEMA %I GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO app', current_schema());
                EXECUTE format('ALTER DEFAULT PRIVILEGES IN SCHEMA %I GRANT USAGE, SELECT, UPDATE ON SEQUENCES TO app', current_schema());
                EXECUTE format('ALTER DEFAULT PRIVILEGES IN SCHEMA %I GRANT EXECUTE ON FUNCTIONS TO app', current_schema());

                -- Only what the migration role owns: granting on anything else would fail and stop the update.
                FOR object IN
                    SELECT c.oid::regclass AS name, c.relkind AS kind
                    FROM pg_class c
                    WHERE c.relnamespace = current_schema()::regnamespace
                      AND c.relkind IN ('r', 'p', 'v', 'm', 'S')
                      AND pg_get_userbyid(c.relowner) = current_user
                LOOP
                    IF object.kind = 'S' THEN
                        EXECUTE format('GRANT USAGE, SELECT, UPDATE ON SEQUENCE %s TO app', object.name);
                    ELSE
                        EXECUTE format('GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE %s TO app', object.name);
                    END IF;
                END LOOP;

                IF to_regclass(format('%I.audit_log', current_schema())) IS NOT NULL THEN
                    REVOKE UPDATE, DELETE, TRUNCATE ON audit_log FROM app;
                END IF;
            END $$
            SQL);
    }

    /** Nothing to undo: these are the rights the role always had. */
    public function down(): void {}
};
