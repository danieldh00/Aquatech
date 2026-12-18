# Old app removed (Melding: TAK-0201)

Status 2026-12-18. Daniël approved removing the old hub app (the webshop runs fully on the Vue pages, all switches on).

## Done in this PR
- `hub/`, root `docker-compose.yml`, `.env.example`, `tests/layout`, `scripts/omzetting`, `scripts/shop-ssr` and the hub-only skills are gone.
- nginx, compose, smoke test, backend and frontend run without the old app (see `docs/hub-verwijderen-blokkades.md`, every row resolved).
- Release tooling in `scripts/release/`; `VERSION` (1.98.2 at the move), `CHANGELOG.md`, `backend/resources/releases/releases.js`.
- Servertaak 034 + `ops/servertaken/0013-oude-app-verwijderen.sh` with test `tests/0013.test.sh`; 0004 refuses after it ran.
- Workflow PR 1134 (merged first by Daniël): release/version/rooktests/guards on the new paths, Hub CI and layout check removed.

## Deviations
- `?voorbeeld=1` (preview of unpublished shop content) now shows the published content; a follow-up melding restores a concept preview in Laravel.
- `/api/shop/prices` and `/api/shop/orders` still accept the shop key path without a session; removing it is a follow-up melding.
- The `*:import-oud` commands and the old schema `aquatech` stay (no longer run, no longer readable for `app_migrate`).
- Guard hooks under `.claude/hooks/` keep inert rules for hub/ paths (changing hooks needs Daniël's OK).

## For Daniël
1. Merge workflow PR 1134, then this PR merges by itself after the reviews.
2. Run the fixed server command: task 034 makes a final backup and removes the old app container.
