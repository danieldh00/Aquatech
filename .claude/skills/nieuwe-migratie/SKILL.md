---
name: nieuwe-migratie
description: Make a database migration in backend/ (Laravel) following the rules for number, uuid, timestamptz, cents, tenant_id and row-level security.
---

# New migration

1. Number: the next free number on `develop` (four digits):
   `git fetch -q origin develop && git ls-tree --name-only origin/develop backend/database/migrations/ | grep -oE '/[0-9]{4}_' | sort | tail -1`.
   The PR check `version-must-increase` refuses a number that another pushed branch or `develop` already has and names a
   free one: rename your migration to it. (`docs/omzetting/migratienummers.md` only describes the ranges of the conversion.)
2. File `backend/database/migrations/NNNN_<description_in_snake_case>.php`. A migration that is on `master` is never
   changed (the guardrail `applied-migrations` blocks that); make a new one.
3. Rules:
   - `$table->uuid('id')->primary();` and in the model `use HasUuids;`
   - every domain table has `foreignUuid('tenant_id')`, an index that starts with `tenant_id`, and the model uses
     `BelongsToTenant`; explain a table without `tenant_id` in the PR
   - a new table with `tenant_id` enables row-level security with the policy `tenant_isolation` in the same migration
     (copy the statements of migration 0649)
   - times: `timestampTz(...)`, `timestampsTz()`; stored in UTC, shown in Europe/Amsterdam
   - money: `bigInteger('<name>_cents')`, never float or decimal
   - foreign keys with `foreignUuid(...)->constrained()` and a deliberate `onDelete`
   - indexes on columns that are filtered or sorted on (`tenant_id` first)
   - a working `down()`
   - the previous version of the app keeps working: a new column is nullable or has a default; removing or renaming a
     column or table takes two PRs (add first, remove later)
4. Run `cd backend && php artisan test --filter='MigrationNumberingTest|DatabaseConventionsTest|TenantColumnTest|RowLevelSecurityTest'`
   and then the tests of your domain.
5. Finish with `/pr-afronden`.
