# backend/CLAUDE.md

Backend of AquaTech Hub (ADR 0010): Laravel 13 (PHP 8.5). The app is a JSON API under `/api`, plus `/sanctum/csrf-cookie`
and `/up`. The webshop pages and their form posts are in `routes/shop.php` (`app/Domains/Webshop/Storefront/`), those of
aquatechservice.nl in `routes/website.php` (`app/Domains/Website/`); both render Vue through Inertia SSR. No Blade.

Architecture: `docs/ARCHITECTUUR-NIEUW.md`.

## Structure

- `app/Domains/<Topic>/` per domain:
  - `<topic>-routes.php` with the routes (loaded automatically by `routes/api.php`)
  - invokable controllers, FormRequests, Resources, models, services and policies of that domain, each in a small file
- `app/Models/User.php` stays at the default place (Laravel auth expects it there).
- `app/Support/Tenancy/`: `Tenant`, `Tenancy` and the trait `BelongsToTenant`.
- A domain uses another domain only via an explicit service, not via its models.

## Rules

- **Tenancy (ADR 0011):** every domain model uses `BelongsToTenant`, every domain table has `tenant_id`.
  There is exactly one organization. A query outside the models filters on `tenant_id` itself.
  `tests/Feature/Fundament/TenantColumnTest.php` guards the column.
- **Row-level security (ADR 0162):** a new table with `tenant_id` enables RLS and the policy `tenant_isolation` in its
  own migration (copy the statements of migration 0649); `RowLevelSecurityTest` guards it. The runtime role `app` sees
  only rows of the organisation its connection set (`TenantDatabaseSession`).
- Every route: `auth:sanctum` (unless deliberately public), a `throttle` limit (without a name it counts per route: `OwnThrottle`; give a name to share one counter), and a FormRequest for input.
- A new public form also gets a captcha action.
- Responses contain only explicitly chosen fields (API Resources or arrays), never a whole model.
- Tests per route: 401, 403, 404, 422 and the success case.
- Data model: ids as uuid, times as timestamptz in UTC, money in whole cents as integer (ADR 0016).
- Money cores (quote, invoice, prices, discount, VAT) live only here, not in the frontend (ADR 0016).
- Migrations: new file `NNNN_<description>.php` with the next free number on `develop` (skill `/nieuwe-migratie`).
  `tests/Unit/MigrationNumberingTest.php` guards unique numbers within the branch; the check `version-must-increase` compares
  with the other branches. A migration that is on `master` is no longer changed; expand first, shrink later.
- `tests/Feature/Fundament/DatabaseConventionsTest.php` guards PostgreSQL, uuid and timestamptz.
- Tests run on PostgreSQL (`app_test`), never SQLite; set `DB_*` or `DB_URL` via the environment.
- Login and 2FA: Fortify headless under `/api/auth` (ADR 0013). The audit log is append-only.
- Rights per domain (ADR 0020, 0168): the list is in `app/Domains/Team/Rights.php`, roles are rows in `roles`.
  A route gets `right:<domain>`: reading then needs `<domain>.inzien`, any other method `<domain>.bewerken`. Deleting and
  heavy actions add `right:<domain>.volledig` or an action (`right:voorraad.correctie`); `a|b` = one of them. In code
  `$user->hasRight('<key>')`. `RouteRightsTest` fails on a route without a right and on a write with only `inzien`.
  Cost prices, margins, sales amounts and customer contact details leave the server only with `gegevens.*`: a new field
  of that kind goes in `Team/SensitiveData.php` (JSON) and is checked by hand in exports, PDF and MCP tools.
  A person may differ from the role (`users.right_changes`, ADR 0171): always ask `$user->hasRight()`, never
  the role. `Rights::ADMIN_ONLY` (inkoop, purchase prices, margins, costing) cannot be given to anyone but Beheerder.
  With multiple users preload the role (`with('role')`). 2FA is required with `beheer`, `instellingen.*`, `systeem.*` and
  any right on customers, quotes, sales orders or invoices (`Rights::requireTwoFactor`, ADR 0198).
  Another domain looks up a role via `Team\RoleLookup`, not via the model.
- Tests: `User::factory()->admin()` (admin with 2FA), `->withRole('<key>')`, `->disabled()`, `->invited()`,
  `->withRights(...)` (with 2FA when those rights need it), `->withTwoFactor()`, `->withoutTwoFactor()`.
- Online payments in tests: `FakePayments::use()` (`tests/Support`), never an own stand-in for the payment provider.
- Mail goes via the mailer `graph` and always via the queue (ADR 0019). Check: `php artisan mail:test`.
- PHPStan level max and Pint must be clean; coverage at least 80%.
- Core files (`bootstrap/app.php`, `routes/api.php`, `config/*`, `app/Providers/*`, migrations) are changed by one thread at a time: check that no other open
  branch touches them.

## Commands

```sh
composer install && php artisan test
vendor/bin/phpstan analyse && vendor/bin/pint --test
```

In a cloud session (Ubuntu 24.04 has PHP 8.3) `bash scripts/php85-installeren.sh` sets up PHP 8.5 and `vendor/`:
from archives in the project files (`/mnt/project-files/tools/`, about 20 seconds), otherwise built and then
kept (first time about 15 minutes). The SessionStart hook `session-start-nieuw.sh` does this by itself if the archives
are there. After that `php artisan test` and PHPStan run locally; do not count on an extra CI round.
