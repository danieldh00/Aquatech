---
name: nieuwe-route
description: NEW stack (backend/, Laravel JSON API). Add an API route in a domain folder with auth, tenant, limit, FormRequest, explicit fields and tests on 401/403/404/422. For hub/ use /route-toevoegen.
---

# New API route (new stack)

Only for `backend/` (Laravel). A route in the existing Express app (`hub/`) goes via `/route-toevoegen`.

1. Decision ladder: must the endpoint exist, is there one already, can Laravel already do it?
2. Domain folder: `backend/app/Domains/<Topic>/`. If it does not exist yet, create `<topic>-routes.php`
   (loaded automatically by `routes/api.php`).
3. Route: always `auth:sanctum` (unless deliberately public, then explain in the PR) and a `throttle:` limit.
4. Tenant: the model uses `BelongsToTenant`, so queries stay within the user's organization.
   Always look up an id from the URL within the tenant; a record of another organization gives 404.
   Never work around the tenant scope without explaining it in the PR.
5. Input: one FormRequest per action (`<Action><Topic>Request.php`) that validates body, query and route
   parameters. Authorization via a Policy, called in `authorize()` or the controller.
6. Controller: one small invokable controller per action. Queries with `select([...])` on only the needed
   columns, relations with `with()` (strict mode catches N+1 and lazy loading). No `SELECT *`.
7. Response: only explicitly chosen fields (API Resource or array), never a whole model. Times as
   ISO 8601 in UTC; the frontend shows them in Europe/Amsterdam. Money in cents (integer).
8. Tests in `backend/tests/Feature/Domains/<Topic>/`: 401 without login, 403 without right, 404 for an
   unknown id **and for an id of another tenant**, 422 for bad input, and the happy path.
9. Run `php artisan test --filter=<Topic>`, `vendor/bin/phpstan analyse` and `vendor/bin/pint --test`.
10. The frontend uses the endpoint via `frontend/src/api/<topic>.ts` with Zod validation of the response
    (see `/nieuw-scherm`).
