<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Retention of the audit log (AVG, settings ipRetentionDays and auditRetentionDays, as in the old app). The log stays
 * append-only for everyone; the only way to change it is the function audit_log_apply_retention, which runs as the owner
 * and can only:
 * - empty the IP address of entries older than the IP retention (at least 1 day), nothing else on the row;
 * - delete entries older than the audit retention (at least 30 days).
 * The trigger allows exactly that while the function runs (transaction-local flag) and refuses everything else. The
 * flag alone is not enough: any session can set it, so the trigger also requires that the statement runs as the owner
 * of the function, which for the runtime role `app` is only true inside the SECURITY DEFINER function.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_log_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF current_setting('aquatech.audit_retention', true) = 'on'
                    AND current_user = (
                        SELECT pg_get_userbyid(proowner) FROM pg_proc
                        WHERE oid = to_regprocedure('audit_log_apply_retention(uuid, integer, integer)')
                    ) THEN
                    IF TG_OP = 'UPDATE'
                        AND NEW.ip_address IS NULL
                        AND NEW.id = OLD.id AND NEW.tenant_id = OLD.tenant_id AND NEW.event = OLD.event
                        AND NEW.user_id IS NOT DISTINCT FROM OLD.user_id
                        AND NEW.user_agent IS NOT DISTINCT FROM OLD.user_agent
                        AND NEW.context IS NOT DISTINCT FROM OLD.context
                        AND NEW.occurred_at = OLD.occurred_at THEN
                        RETURN NEW;
                    END IF;
                    IF TG_OP = 'DELETE' AND OLD.occurred_at < now() - interval '30 days' THEN
                        RETURN OLD;
                    END IF;
                END IF;
                RAISE EXCEPTION 'audit_log is append-only' USING ERRCODE = 'insufficient_privilege';
            END $$
            SQL);

        DB::statement(<<<'SQL'
            CREATE FUNCTION audit_log_apply_retention(p_tenant uuid, p_ip_days integer, p_keep_days integer)
            RETURNS TABLE (ips_cleared integer, entries_removed integer)
            LANGUAGE plpgsql SECURITY DEFINER SET search_path FROM CURRENT AS $$
            DECLARE
                cleared integer;
                removed integer;
            BEGIN
                IF p_ip_days IS NULL OR p_ip_days < 1 OR p_keep_days IS NULL OR p_keep_days < 30 THEN
                    RAISE EXCEPTION 'audit retention out of range' USING ERRCODE = 'invalid_parameter_value';
                END IF;
                PERFORM set_config('aquatech.audit_retention', 'on', true);
                UPDATE audit_log SET ip_address = NULL
                    WHERE tenant_id = p_tenant AND ip_address IS NOT NULL AND occurred_at < now() - make_interval(days => p_ip_days);
                GET DIAGNOSTICS cleared = ROW_COUNT;
                DELETE FROM audit_log WHERE tenant_id = p_tenant AND occurred_at < now() - make_interval(days => p_keep_days);
                GET DIAGNOSTICS removed = ROW_COUNT;
                PERFORM set_config('aquatech.audit_retention', 'off', true);
                RETURN QUERY SELECT cleared, removed;
            END $$
            SQL);

        DB::statement('REVOKE ALL ON FUNCTION audit_log_apply_retention(uuid, integer, integer) FROM PUBLIC');
        DB::statement(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'app') THEN
                    GRANT EXECUTE ON FUNCTION audit_log_apply_retention(uuid, integer, integer) TO app;
                END IF;
            END $$
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS audit_log_apply_retention(uuid, integer, integer)');
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_log_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'audit_log is append-only' USING ERRCODE = 'insufficient_privilege';
            END $$
            SQL);
    }
};
