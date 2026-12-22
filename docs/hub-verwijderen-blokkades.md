# Removing hub/: what depended on it and how it was resolved

Inventory of Melding TAK-0191 (2026-12-18), resolved by Melding TAK-0201 (Daniël 2026-12-18: the old hub may go,
the webshop runs fully on the Vue pages). `hub/` is gone from the repository; servertaak 034 removes the old app
container after a final backup.

| # | What depended on hub/ | Resolution (TAK-0201) |
|---|---|---|
| 1 | Web image copied old shop code and shared frontend files | Shop assets live in `frontend/shop-assets/`; the shop parity tests read golden answers (`frontend/src/shop/__tests__/golden/`) recorded once from the old storefront. |
| 2 | App image copied the old release notes | `backend/resources/releases/releases.js` (config `news.releases_file`). |
| 3 | Release workflow bumped version, changelog and notes in hub/ | `scripts/release/release-notes.js` writes `VERSION`, `CHANGELOG.md`, `releases.js`; workflow PR (merged first) works with and without hub/. |
| 4 | Workflows with hub/ paths or test suites | Hub CI (`ci.yml`), `layout.yml` and the Trivy scan of the old image removed; `release.yml`, `version.yml`, `rooktests.yml`, `guards.yml` use the new paths. |
| 5 | Old app as fallback and old shop as emergency switch | nginx sends `/app/` to the SPA and everything else to Laravel; `@old_shop`, `:8082`, `/__shop-vm/`, the `shopVue*`/`shopPhpModels` switches and the Bewaking check `oude-winkel-verkeer` are gone. |
| 6 | PostgreSQL, tunnel, pg-backup and master key in the old compose project | Stay where they are on purpose (`/opt/apps/aquatech`, `deploy/apps01/`): only the old app container leaves (`compose.zonder-oude-app.yml`: profile, the tunnel no longer waits for it). Moving them under `ops/` is follow-up work. |
| 7 | Old master key for taking over encrypted data | Not mounted in the stack any more; 0013 deletes the stack's copy. The original stays in `/opt/apps/aquatech/secrets/master-key` (needed to read old backups). |
| 8 | `*:import-oud --auto` at every migration start | Removed from `ops/docker/app/entrypoint.sh` (the take-over ran in December); 0013 revokes the read rights and BYPASSRLS of `app_migrate` on schema `aquatech`. The import code itself stays for a follow-up melding. |
| 9 | Backend tests reading hub/ files | Removed or replaced by fixtures. |
| 10 | Server task list in hub/ | `deploy/apps01/pve/servertaken.sh` is the only list (test `deploy/apps01/tests/servertaken-list.test.js`); the host script tests moved to `deploy/apps01/tests/`. |
| 11 | Documentation and work rules | `CLAUDE.md`, `AGENTS.md`, `README.md`, `ops/README.md`, `docs/WERKWIJZE.md` rewritten for the stack without hub/. |

## Follow-up (own meldingen)
- Done in TAK-0203: `?voorbeeld=1` concept preview (staff with `beheer`); `/api/shop/prices` and `/api/shop/orders` need the shop session; `*:import-oud` and `import:nieuws` code removed; test environment `hub-proef` (`compose.proef.yaml`, 0003, `OLD_APP_IMAGE` in 0002) removed; review prompts retargeted; Hub CI `ci.yml` removed (workflow PR).
- Still open: drop the old schema `aquatech` (only after Daniël's OK, via a servertaak with a backup first).
- Still open: old database scripts in `deploy/apps01/` (`local-db.sh`, `pitr-restore.sh`, `wal-setup.sh`, `runtime-role.sh`, `update.sh`, `setup-app-update.sh`) and the subcommands `update`/`migraties`/`status` of `pve/servertaken.sh` still target the old app; WAL/PITR checks still read schema `aquatech`. Needs a short design (retarget to `hub-prod` and schema `hub`, or retire), because WAL/PITR and the fixed command are live.
- Still open: guard hooks in `.claude/hooks/` carry rules for hub/ paths (harmless, never match); changing hooks needs Daniël's OK.
- Done in TAK-0337: `ops/docker/web/egress.proef.conf` and its check in `ops/smoke-test.sh` removed.
