---
name: nieuwe-route
description: Add an API route in backend/ (Laravel JSON API) in a domain folder with auth, right, tenant, limit, FormRequest, explicit fields and tests on 401/403/404/422.
---

# New API route

1. Decision ladder: must the endpoint exist, is there one already, can Laravel already do it?
2. Domain folder `backend/app/Domains/<Topic>/`. If it does not exist yet, create `<topic>-routes.php` in it
   (loaded automatically by `routes/api.php`).
3. Route: `auth:sanctum` (unless deliberately public, then explain in the PR), `right:<domain>` and a `throttle:` limit.
   `right:<domain>` needs `<domain>.inzien` to read and `<domain>.bewerken` for any other method; deleting and heavy
   actions add `right:<domain>.volledig` or an action. `RouteRightsTest` guards this; details in `backend/CLAUDE.md`.
4. Tenant: the model uses `BelongsToTenant`, so queries stay within the user's organization. Look up an id from the URL
   within the tenant; a record of another organization gives 404. Explain any work around the tenant scope in the PR.
5. Input: one FormRequest per action (`<Action><Topic>Request.php`) that validates body, query and route parameters.
6. Controller: one small invokable controller per action. Queries with `select([...])` on only the needed columns,
   relations with `with()` (strict mode catches N+1 and lazy loading).
7. Response: only explicitly chosen fields (API Resource or array), never a whole model. Times as ISO 8601 in UTC, money
   in whole cents. Cost prices, margins, sales amounts and customer contact details go through `Team/SensitiveData.php`.
8. Tests in `backend/tests/Feature/Domains/<Topic>/`: 401 without login, 403 without right, 404 for an unknown id and
   for an id of another tenant, 422 for bad input, and the happy path.
9. Run `php artisan test --filter=<Topic>`, `vendor/bin/phpstan analyse` and `vendor/bin/pint --test`.
10. The frontend uses the endpoint via `frontend/src/api/<topic>.ts` with Zod validation (see `/nieuw-scherm`).
