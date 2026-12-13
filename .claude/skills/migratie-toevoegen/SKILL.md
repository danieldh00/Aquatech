---
name: migratie-toevoegen
description: Add a database migration to PG_MIGRATIONS (positional number, migration policy, row-types, test data).
---

# Add a migration

Work only in `hub/backend/src/database/pgschema.js` (`PG_MIGRATIONS`), PostgreSQL only.

1. `git fetch origin master` and take the next free number on `origin/master` (migrations are positional; rebase again right before the merge). A thread with a migration works alone: no other code thread at the same time.
2. Backward compatible: the previous app version must still be able to read the database. `DROP TABLE|COLUMN`, `RENAME`, `SET NOT NULL`/`TYPE` needs a line `-- contract: <reason>` (`test/migration-policy.test.js`).
3. Ids are `uuid` (`crypto.randomUUID()`), never `''` as empty (use NULL). Every table gets `tenant_id` with RLS; a new `WHERE`/`ORDER BY` on a growing table gets an index with `tenant_id` first.
4. Run `npm run row-types` (needs TEST_DATABASE_URL) and commit `src/database/row-types.js`.
5. Test data along: `backend/src/platform/test-data.js`; `test/testdata.test.js` fails on an empty table with `tenant_id`.
6. Tests: `test/postgres.test.js`, `test/tenant-filter.test.js` (`node tools/tenant-filter.js --update` only with a reason), `test/uuid-migration.test.js`.
7. `changes/<name>.md`; never touch `version`, CHANGELOG or releases.js.
