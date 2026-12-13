# Parity: rights per role, encrypted queued mails (2026-12-13)

## Rights per role (old vs new)

- `scripts/omzetting/pariteit/rechten.mjs` starts the old app (`hub/`) on a test database, makes one account per default
  role (beheerder, installateur, planner, picker, klant) and calls every old API route that also exists in the new stack
  (matched on method + path via `php artisan route:list`). 401/403 = denied, 404 = unknown, anything else = allowed.
  Output: `backend/tests/Fixtures/Pariteit/rechten.json` (188 routes × 5 roles). `--check` reports a stale fixture.
- `tests/Feature/Pariteit/RechtenPerRolTest.php` calls the same routes in the new stack with the same roles and
  compares where both sides give a decisive answer (more than 300 comparisons).
- Accepted differences (reason in the test):
  - Back-ups for beheerder: the old app allowed only a main admin; the new stack has no main admin (ADR 0017).
  - Planner API (catalog, plan/*, plans, sprinkler library) for planner and picker: open in the old API, the old UI
    already required `plannen`; the new stack requires the right.
  - `GET api/quotes` for klant: customers read quotes via the portal; for planner/picker the right `offertes` applies.
  - Closing a stock count with a wrong password: old 403, new 422.

Run:

```sh
cd hub/backend && npm install --ignore-scripts && git checkout package-lock.json && cd ../..
TEST_DATABASE_URL=postgres://… node --import ./hub/backend/test/helpers/fast-scrypt.js scripts/omzetting/pariteit/rechten.mjs
```

## Queued mails encrypted

Every queued mail with customer data now implements `ShouldBeEncrypted` (quote, quote decision, invoice, payment
reminder, season reminder, service request, purchase order, supplier tracking, shipment proof, quote request, stock
alert, appointment answer, drawing submitted). `tests/Unit/QueuedMailEncryptionTest.php` fails on a new queued mail
without it; mails without customer data are on its allow-list with a reason.

## Freight and work order cores

- `scripts/omzetting/pariteit/vracht.mjs` → `tests/Unit/Pariteit/VrachtTest.php`: freight rule per level
  (`FreightRules::resolve`) and spreading an invoice over the lines (`FreightAllocation::allocate`), 250 cases each.
  Exact match, no accepted difference.
- `scripts/omzetting/pariteit/werkorder.mjs` → `tests/Unit/Pariteit/WerkorderTest.php`: steps (site order, phases,
  hours), materials and progress of a work order from quote lines, 200 cases. Exact match; only the internal step and
  material ids differ (old: one counter for both lists).
