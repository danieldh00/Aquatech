# Row-level security per organisation (TAK-0306)

## Wat er staat
- Migration 0649: ENABLE ROW LEVEL SECURITY + policy `tenant_isolation` on every table with tenant_id (ADR 0162).
- `App\Support\Tenancy\TenantDatabaseSession` (registered in AppServiceProvider) sets `app.tenant_id` per connection before its first query, again after a reconnect or a rollback that undid it.
- `RowLevelSecurityTest`: every tenant table has the policy; as a non-owner role without BYPASSRLS no rows without the setting, none of tenant A as tenant B, a row cannot move to another tenant; the hook sets the setting and survives a rollback.
- Smoke test: `app` has no BYPASSRLS, owns no table, sees nothing without the setting and its own rows with it. `10-roles.sh` sets NOBYPASSRLS explicitly.

## Wat nog niet
- No FORCE ROW LEVEL SECURITY (reason in ADR 0162).
- Tenant per request: still the oldest row of `tenants` (one organisation).

## Keuzes van de bouwer
- Setting via a `beforeExecuting` hook instead of at connection creation, so commands without queries (image build) never connect.

## Handwerk voor de eigenaar
- None: the migration runs with the normal update.
