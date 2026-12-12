<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Audit log is append-only at database level (ASVS 7.3). A trigger refuses every UPDATE and DELETE, whoever
 * runs it; on top of that the runtime role `app` loses the rights, including TRUNCATE (which no row trigger sees). The role only exists in the Docker stack (ops/docker/db/10-roles.sh), so the
 * statement is skipped elsewhere (tests, local).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE FUNCTION audit_log_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'audit_log is append-only' USING ERRCODE = 'insufficient_privilege';
            END $$
            SQL);
        DB::statement('CREATE TRIGGER audit_log_append_only BEFORE UPDATE OR DELETE ON audit_log FOR EACH ROW EXECUTE FUNCTION audit_log_append_only()');

        DB::statement(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'app') THEN
                    REVOKE UPDATE, DELETE, TRUNCATE ON audit_log FROM app;
                END IF;
            END $$
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS audit_log_append_only ON audit_log');
        DB::statement('DROP FUNCTION IF EXISTS audit_log_append_only()');

        DB::statement(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'app') THEN
                    GRANT UPDATE, DELETE ON audit_log TO app;
                END IF;
            END $$
            SQL);
    }
};
