---
name: nieuwe-migratie
description: NEW stack (backend/, Laravel). Make a database migration following the rules (number per domain, uuid, timestamptz, cents, tenant_id). For hub/ use /migratie-toevoegen.
---

# New migration (new stack)

Only for `backend/` (Laravel). A migration for the existing app in `hub/` (`PG_MIGRATIONS`) goes via
`/migratie-toevoegen`.

1. Number: every domain has its own number range. Find the block of your domain in `docs/omzetting/migratienummers.md`
   and take the next free number in it (four digits). If your domain is not there, coordinate
   first; never take a number from another domain's block.
2. Make `backend/database/migrations/NNNN_<description_in_snake_case>.php`. Never change a migration that
   is already on `master` (the guardrail `applied-migrations` blocks that); make a new one.
3. Write the migration with these rules:
   - `$table->uuid('id')->primary();` and in the model `use HasUuids;`
   - **every domain table has `tenant_id`** (`foreignUuid('tenant_id')`, with an index that starts with
     `tenant_id`) and the model uses the trait `BelongsToTenant`; explain a table without `tenant_id` in the PR
   - times: `timestampTz(...)`, `timestampsTz()`; stored in UTC, shown in Europe/Amsterdam
   - money: `bigInteger('<name>_cents')`, never float or decimal
   - foreign keys with `foreignUuid(...)->constrained()` and a deliberate `onDelete`
   - indexes on columns that are filtered or sorted on (`tenant_id` first)
   - a working `down()`
   - backward compatible with the previous version (add first, remove later): removing or renaming a column
     or table takes two PRs; a new column is nullable or has a default
4. Do not update a marker file: `docs/omzetting/migratienummers.md` contains only the blocks and `MigrationNumberingTest`
   reads the numbers from the folder. The PR check `version-must-increase` refuses a number that another pushed branch
   or `develop` already has: rename your migration to the free number in its message.
5. Run `cd backend && php artisan test --filter='MigrationNumberingTest|DatabaseConventionsTest'` and then
   the tests of your domain.
6. Finish with `/pr-afronden` (fragment in `changes/`, status file in `docs/stand/`).
