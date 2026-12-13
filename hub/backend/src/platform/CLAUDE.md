# Platform, beveiliging en database (backend/src/platform, beveiliging, database)

Only the rules for these folders; on conflict the root `CLAUDE.md` wins. The full memory is in the root `CLAUDE.md` (search by term).

- Every query on a table with `tenant_id` filters on it (`tenant_id = req.tenantId`); always look up ids from the URL together with the tenant. `test/tenant-filter.test.js` guards this. Code that deliberately works across organizations uses `asSystem`/`pinSystem`.
- SQL is PostgreSQL (`?` parameters, helpers in db.js; SQLite no longer exists). No `SELECT *`/`t.*`, no N+1. `db.async` only for single queries, never a transaction.
- New migration: only `PG_MIGRATIONS` (pgschema.js); a new `WHERE`/`ORDER BY` on a growing table gets an index with `tenant_id` first.
- Secrets as `type: 'secret'` in settings.js (encrypted with `vault`), never in logs, `audit` detail or frontend. A setting for an external system gets `liveOnly: true`.
- An error with a cause: `withCause(res, error)`; never `error.message` of an internal error in `message`. Mail errors via `mailFailure(error)`.
- A new module with its own settings or settings API fills in `configuration` in `modules.js`. New integrations get a check in `createMonitoringChecks`.
- Outgoing connections to hosts entered by a tenant via `netguard.publicAddress`. Every public or expensive endpoint gets a limit.
- A new feature gets test data in `test-data.js` (`buildTestData`/`seedFeatures`).
