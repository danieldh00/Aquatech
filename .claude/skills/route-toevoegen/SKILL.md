---
name: route-toevoegen
description: Add a new API route (rights, tenant filter, limit, captcha, db.async, tests, offline).
---

# Add API route

Go through this before you make the PR (details in CLAUDE.md, sections *Checklist voor elke nieuwe feature* and *Beveiliging*).

1. **Does it belong here?** Look for an existing route or helper first (decision ladder). A route belongs in the folder of its topic under `hub/backend/src/` (new file in kebab-case, with header comment, `// @ts-check` and a comment block per function).
2. **Rights**: `requireRight(right)` on the server (right in `frontend/shared/roles.js`); the frontend only hides. A customer sees only own data (`customer_id`), never internal fields.
3. **Tenant**: every query filters on `tenant_id = req.tenantId`; always look up ids from the URL together with the tenant. `node tools/tenant-filter.js` must not fail (exception only with a reason).
4. **Queries**: no `SELECT *`, no query per line, a new `WHERE`/`ORDER BY` on a growing table gets an index (migration: skill `migratie-toevoegen`). Heavy read route = `db.async` and measure with `tools/load-measure.js`. A list that can grow paginates (`limit`/`offset`, response with `total`).
5. **Input**: sanitize server-side, parameters via `?`, own `express.json({ limit })` for body routes, do not circumvent the `Sec-Fetch-Site` check. Ids are uuid (`crypto.randomUUID()`).
6. **Public or expensive?** Limit per visitor with `createRateLimiter` + `clientKey(req)`; public form: captcha action in `ACTIONS` and `captchaGate` after the limit and before the work. Outgoing connection to a host entered by a tenant: `netguard.publicAddress`.
7. **Errors**: own error response after `catch` with `withCause(res, error)`; never `error.message` of an internal error in `message`.
8. **Setting or module**: a non-essential function gets a switch (see CLAUDE.md, section *Modules aan/uit met onderdelen*); a setting that drives an external system is `liveOnly`; a secret is `type: 'secret'`.
9. **Offline** (only if the route must work offline): `CACHEABLE`/`QUEUEABLE` in `offline-core.js`, `Idempotency-Key`.
10. **Tests** (PostgreSQL, `TEST_DATABASE_URL`): other tenant gives 404, missing right gives 403, invalid input gives 400; shared helpers from `test/helpers/`. Extend `test/queries.test.js` for a new route. Test data: `platform/test-data.js` if a table or status is added.
11. `npm run typecheck`, `npm run codestyle`, then only the touched tests (`node --test test/<name>.test.js`). Then skill `pr-voorbereiden`.
