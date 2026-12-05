---
name: migratie-toevoegen
description: Een databasemigratie toevoegen aan PG_MIGRATIONS (positioneel nummer, migratiebeleid, row-types, testdata).
---

# Migratie toevoegen

Werk alleen in `hub/backend/src/database/pgschema.js` (`PG_MIGRATIONS`), alleen PostgreSQL.

1. `git fetch origin master` en neem het eerstvolgende vrije nummer op `origin/master` (migraties zijn positioneel; rebase vlak voor de merge opnieuw). Een thread met een migratie werkt alleen: geen andere codethread tegelijk.
2. Backward compatible: de vorige app-versie moet de database nog kunnen lezen. `DROP TABLE|COLUMN`, `RENAME`, `SET NOT NULL`/`TYPE` vraagt een regel `-- contract: <reden>` (`test/migration-policy.test.js`).
3. Id's zijn `uuid` (`crypto.randomUUID()`), nooit `''` als leeg (gebruik NULL). Elke tabel krijgt `tenant_id` met RLS; een nieuwe `WHERE`/`ORDER BY` op een groeiende tabel krijgt een index met `tenant_id` vooraan.
4. Draai `npm run row-types` (TEST_DATABASE_URL nodig) en commit `src/database/row-types.js`.
5. Testdata mee: `backend/src/platform/test-data.js`; `test/testdata.test.js` faalt bij een lege tabel met `tenant_id`.
6. Tests: `test/postgres.test.js`, `test/tenant-filter.test.js` (`node tools/tenant-filter.js --update` alleen met reden), `test/uuid-migration.test.js`.
7. `changes/<naam>.md`; nooit `version`, CHANGELOG of releases.js aanraken.
