# ADR 0162: Row-level security per organisation in PostgreSQL

Status: accepted (2026-12-20) · Melding: TAK-0306 (go-live audit N-05) · Adds to ADR 0011

## Context
ADR 0011 left tenant isolation to the Eloquent scope (`BelongsToTenant`) and explicit `tenant_id` filters in query
builder code, and postponed row-level security. The old app had FORCE RLS with a non-owner runtime role (AV-11); the
new stack lost that second line of defence. Daniël 2026-12-20: RLS must be in, as defence in depth and a SaaS
prerequisite. There is still exactly one organisation.

## Decision
1. **Policy on every table with `tenant_id`** (migration 0649): `ENABLE ROW LEVEL SECURITY` and policy
   `tenant_isolation` with `USING` and `WITH CHECK` on `tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid`.
   Without the setting no row is visible or writable. A new table with `tenant_id` enables the same policy in its own
   migration; `tests/Feature/Fundament/RowLevelSecurityTest.php` fails otherwise.
2. **Roles**: the runtime role `app` (services app, queue, scheduler) owns no table and has `NOBYPASSRLS`, so the policy
   applies to it. The owner `app_migrate` (migrations, `pg_restore --role=app_migrate`) and `postgres` (dumps, base
   backups, restore test) are outside it. **ENABLE without FORCE**: FORCE only matters for a role that owns the tables,
   which `app` never does; FORCE would put migrations and restores under the policy without protecting anything more.
3. **How the organisation reaches PostgreSQL**: `App\Support\Tenancy\TenantDatabaseSession` registers a
   `beforeExecuting` hook per connection and runs `set_config('app.tenant_id', <id>, false)` (since TAK-0337 one statement that also looks up the id) just before the first
   query of every new or re-established connection (web request, queue worker, scheduler, command). It is set again after
   a rollback that undid it (a `SET` inside a rolled-back transaction is rolled back by PostgreSQL). A connection that
   never queries (image build: `config:cache`, `route:cache`) never connects. Before `tenants` exists or has a row (a
   fresh migrate, run by the owner) nothing is set, checked with `to_regclass` so no failing query aborts a migration's
   transaction. The id is the oldest row of `tenants`, as `Tenancy::id()`.

## Consequences
- A query that forgets `tenant_id` (raw SQL, query builder) can no longer return or change another organisation's rows
  through the runtime role. It does not protect against SQL injection: injected SQL could change the setting.
- The test database user is a superuser and bypasses RLS; the behaviour is tested by switching to a throwaway role like
  `app`. The compose smoke test checks the real roles: `app` has no BYPASSRLS, owns no table, sees no rows without the
  setting and only its own organisation's rows with it.
- Out of scope: resolving the organisation per request (still one organisation), onboarding a second one, tenant UI.
