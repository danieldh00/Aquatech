# ADR 0167: Branch `develop` for development work, apps01 as development environment with test data

Status: accepted (2026-12-22). Decision of Daniël, 2026-12-22: builders work on `develop`; after his tests `develop` is
merged into `master`. `develop` runs on aquatech.den-hollander.com (apps01), `master` on the VPS (develop.aquatechshop.nl,
staging and later production, ADR 0164-0166). apps01 gets test data so a feature (e.g. returns) can be tried without
walking the whole flow; the existing accounts stay the only way in. Real work still happens on apps01 for now, so the
switch of apps01 to `develop` is a separate step Daniël takes once real work has moved to the VPS.

## Decision
1. **Branches.** Builder PRs target `develop`. CI, Claude code and security review and the version check run on PRs to
   `develop` and `master` alike. `release.yml` stays on `master` only: its admin push token
   must never be in scope for a workflow run from `develop` (the YAML comes from the pushed ref). `changes/` fragments
   collect on `develop` and are bumped on `master` after the `develop` -> `master` merge; `develop` shows the last
   `master` version until `master` is merged back. Workflow files are a separate PR the owner merges (project rule).
2. **Images per branch.** `images.yml` publishes on a push to `develop` the tag `develop` and on `master` the tag
   `master` (plus the commit SHA), both signed by images.yml on that branch.
3. **Signature per channel.** `lib.sh cosign_identity`: a `master` (or `stable`) stack only accepts images signed by
   images.yml on `master`; a `develop` stack accepts `develop` or `master`. A develop build can never start on the VPS,
   whatever tag it carries.
4. **Test data.** `php artisan testdata:vullen` (domain `TestData`) adds a fixed set: 3 customers, 6 articles with stock,
   a supplier, 8 orders (open unpaid/paid/on account, shipped inside and outside the return period, cancelled),
   3 returns (requested, approved, done), 3 quotes, 2 work orders, 3 invoices. Every record has a `TEST-` number or code
   and an `@example.test` address; invoices use their own `TEST-F-` series, so no real number series moves and no real
   customer gets mail. Orders are on account or unpaid (no Mollie refund) and ship with own delivery (no DPD label).
   Users and the organisation are never touched. `--opnieuw` / `--weg` remove the set plus everything made on top of it
   while testing, by following the blocking foreign keys of the database (CASCADE and SET NULL stay with PostgreSQL).
   The domain writes other domains' models directly: an accepted exception to "a domain uses another only via its
   service", because it is development tooling that must not change those domains.
5. **Two locks.** The command refuses unless `config('app.testdata')` (env `TESTDATA=aan`); 0002 only calls it after a
   healthy update when the stack's `.env` has `TESTDATA=aan`. Only servertaak 0023 sets that, and it refuses a stack with
   its own database (`DB_MODE=eigen`, the VPS).
6. **apps01 switch.** `servertaken.sh ontwikkelomgeving aan|uit|testdata-opnieuw|testdata-weg` (servertaak 0023). Host
   task 040 only brings the new servertaken to the server; it switches nothing. The smoke tests after a release must follow
   `master`: the repository variable `SMOKE_BASE_URL` holds the address of the VPS (set at the switch on 2026-12-22; the
   default in `rooktests.yml` is still apps01). Change it when production gets its final address.

## Consequences
- Until the owner sets branch protection on `develop` and recreates it from `master` (the old `develop` from
  November 2026 is stale), builders keep targeting `master`.
- While apps01 still follows `master`, merged `develop` work is only visible on apps01 after the `develop` -> `master`
  merge. Once switched, apps01 runs untested code: real data there is exposed to it, which is why the switch waits.
- Test data follows new features: a PR that adds a table or status a tester needs, extends `TestDataSet` (same rule as
  the old app's test data).
