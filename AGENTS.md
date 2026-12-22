# AGENTS.md — AquaTech Hub

Short entry point for AI agents. Details: `CLAUDE.md` (working memory; wins on conflict), `README.md` (overview), `docs/ARCHITECTUUR-NIEUW.md`.

**The old app (`hub/`, Node/Express) is gone** (Melding: TAK-0201). Old behaviour as reference: `git show 8ab44b2cb104:hub/<path>`. All work is in `backend/` + `frontend/` + `ops/`.

**Meldingen and tasks** come from Daniël's dashboard (TAK-xxxx) and are built by the hourly run and the builder threads the coordinator starts; see the project instructions and `docs/WERKWIJZE.md`.

## What this is
AquaTech Hub: multitenant SaaS for irrigation experts, built from modules (dashboard, Beregeningsplanner, offertes, werkorders, planning, facturen, artikelen/voorraad/inkoop, klanten, portaal, orderpick, PWA, webshop).
Webshop = `/` (Laravel + Inertia SSR with Vue pages), the app = `/app/` (Vue SPA, API under `/api/`). **UI text stays in Dutch.** Code comments and docs: English (see *Language policy* in `CLAUDE.md`).

## Codebase map
| Path | Contents |
|---|---|
| `backend/` | Laravel JSON API and shop pages, one folder per domain in `app/Domains/<Topic>/`, migrations `database/migrations/NNNN_*.php`, tests `tests/`; rules in `backend/CLAUDE.md` |
| `frontend/` | Vue 3 + TypeScript SPA (`src/api/`, `src/views/`, `src/components/`, `src/router/`) and the shop pages (`src/shop/`); rules in `frontend/CLAUDE.md` |
| `ops/` | Docker images (app, web, edge), compose files, servertaken `ops/servertaken/` with tests; rules in `ops/CLAUDE.md`, runbook `ops/README.md` |
| `deploy/apps01/` | host scripts on apps01 for the database container, backups, WAL and the fixed server command `pve/servertaken.sh`; tests in `deploy/apps01/tests/` |
| `deploy/vps/` | the fixed server command of the VPS (`servertaken.sh`); test in `ops/servertaken/tests/vps-servertaken.test.sh` |
| `scripts/release/` | `release-notes.js`: changes/ fragments to `VERSION`, `CHANGELOG.md`, `backend/resources/releases/releases.js` |
| `changes/` | release-notes fragments (see `changes/README.md`) |
| `docs/` | `features/` (one file per feature), `adr/`, `stand/` (status per PR), `omzetting/` (conversion records, frozen) |
| `tests/smoke/` | Playwright smoke tests against the live site (`rooktests.yml`) |
| `.github/workflows/` | `app-ci.yml`, `e2e.yml`, `guards.yml`, `semgrep.yml`, `images.yml`, `security.yml`, `version.yml`, `release.yml`, `rooktests.yml`, `claude-review.yml` |

## Commands
```sh
cd backend && php artisan test && php -d memory_limit=3G vendor/bin/phpstan analyse && vendor/bin/pint --test
cd frontend && npm test && npm run type-check && npm run lint
node --test deploy/apps01/tests/*.test.js scripts/release/*.test.js   # host scripts and release tooling
for t in ops/servertaken/tests/*.test.sh; do bash "$t" </dev/null; done # servertaken
node --test ".claude/hooks/*.test.mjs" ".claude/hooks/__tests__/*.test.mjs"   # guardrail tests
```
Docker is not available in the cloud sandbox. PostgreSQL is the only database (also in tests). Never `pkill -f`; stop a process by its PID.

- **Skills**: `/nieuwe-migratie`, `/nieuwe-route`, `/nieuw-scherm`, `/servertaak`, `/servertaak-toevoegen`, `/pr-afronden`, `/adr-toevoegen`, `/pariteit-check`; subagents `design`, `tenancy-reviewer`, `map`, `callers`, `tests`.
- **Guardrails** (`.claude/settings.json`, `.claude/hooks/guard.mjs`, one rule per file in `.claude/hooks/rules/`): `applied-migrations` (a migration on `master` never changes), `version-files-new-stack` (no manual `VERSION` or `CHANGELOG.md`), `server-commands` (no loose server commands), plus admin-merge, `pkill -f`, working on `master`, force-push, raw GitHub URL without SHA, secrets and model names. A hook message is not a malfunction: change your approach. `lint-file.mjs` runs ESLint (`frontend/`) or Pint (`backend/`) on a changed file.
- Every domain table has `tenant_id` and the model uses `BelongsToTenant`; ids are `uuid`, times `timestamptz`, money in cents.
- `.githooks/pre-push` (refuses a push to `master`, quickly runs ESLint/Pint on changed files) is not enabled automatically: `git config core.hooksPath .githooks`.

## Workflow and PRs
- General workflow: `docs/WERKWIJZE.md`; AquaTech context: `docs/AQUATECH-CONTEXT.md`. **Whoever changes the workflow updates `docs/WERKWIJZE.md` in the same PR.**
- Never work directly on `master`. Branch fresh from `origin/master` (`claude/<name>`); one PR per builder thread; workflow-file changes in their own PR, which Daniël merges.
- `docs/features/` has one short file per existing feature. Check it before building, and add or update the file in the same PR.
- Order: change → touched tests → `changes/<name>.md` → `docs/stand/` file → push → PR → CI green + mandatory **Claude code review** and **Claude security review** → fix findings → auto-merge (skill `/pr-afronden`).
- **Never touch `VERSION`, `CHANGELOG.md` or `backend/resources/releases/releases.js` yourself**; `release.yml` does that after the merge. Docs/CI only: PR label `geen-releasenotes`.
- No model names/IDs in commits, PRs, code or docs. No secrets in repo or chat. Only `Melding: TAK-xxxx` in PRs, commits and code, never names or customer data.

## Server tasks
If Daniël must do something on the server, **never give him a loose command**. Write the script in `ops/servertaken/` with a test (`/servertaak`) and add a numbered task to `deploy/apps01/pve/servertaken.sh` (`/servertaak-toevoegen`); Daniël runs the one fixed command on the PVE host, which runs every open task once (ledger `update/status/host-tasks.json`). For the VPS: a line in `backend/resources/servertaken/vps.txt` and a function in `deploy/vps/servertaken.sh`; its fixed command runs on the VPS itself.

## Business rules to remember
- **Price order**: price factor article > preferred supplier > deepest category > default, then rounding. Business category discount comes on top; wholesale = highest of tier, customer and category (not summed); consumers never get category discount. 
- Every tenant uses its **own AI key**; never a Claude subscription or setup token for AI in the app.
- No hidden text for bots (cloaking); indexing follows the shop's SEO settings in Beheer.
- A new public form gets a captcha action and a limit.
- Never tokens or secrets in logs, audit or frontend.

- **Graphify**: for searching code (`graphify def|callers|importers|outline|query`) the SessionStart hook builds `graphify-out/` (do not commit) and `graphify-guard.sh` points you to the graph on Grep/Read; docs: `graphify section "<heading>"`; see `CLAUDE.md`, section Graphify.

- **Graphify**: for searching code (`graphify def|callers|importers|outline|query`) the SessionStart hook builds `graphify-out/` (do not commit); see `CLAUDE.md`, section Graphify.

## Deploy in brief
Every push to `master` and `develop` builds `aquatech-app` and `aquatech-web` (`images.yml`, Trivy-scanned). Published (`:<sha>` + the channel tag, signed): every `develop` push, and on `master` the run after the version commit or a push without `changes/` fragments. On apps01 the stack `hub-prod` (`/opt/aquatech-hub/hub-prod`) pulls new images every 15 minutes with servertaak 0002 (backup and migration dry run first, rollback on a failed start). `release.yml` turns changes/ fragments into the version and news. The database runs in the container `aquatech-postgres` (schema `hub`; the old schema `aquatech` is dropped after a final dump by servertaak 0014, Melding: TAK-0205) with daily encrypted backups and WAL archiving; the tunnel points to `http://hub-web:8080`. Time zone Europe/Amsterdam.

## Zuinig werken (economical working, fixed workflow, decision Daniël 2026-11-16)
1. **Targeted task**: read only the named files and their direct dependencies; no broad greps; subagents and parallel agents may work on different files (see point 8). `CLAUDE.md` is large: search it in a targeted way (e.g. "Prijsfactor", "Orderpick") instead of reading the whole file.
2. **Reviews cost per run**: every PR to `master` gets a full Claude code review and security review; there is no skip for docs, tests or version bumps. Draft PRs are not reviewed: work in a **draft PR** and mark it *ready for review* only when the work is done, so the reviews do not run on every push. A new push cancels a running review (`cancel-in-progress`).
3. **Locally run only the touched tests first** (`php artisan test --filter`, `npx vitest run <file>`), then push to CI; that saves rounds of push, fail and fix.
4. **Small PRs**: one bounded part per PR; big items are split.
5. **Stop right after the merge**: no extra summaries or verification rounds unless Daniël asks.
6. **Simple jobs** (text, release notes, small fixes) may use a lighter model.
7. Keep project memory compact: no lists of finished PR numbers.
8. **Scouts for search and tests** (`.claude/agents/`, model Haiku): broad repo search (`map`), finding callers (`callers`) and running tests (`tests`) go through these subagents, so the main session stays small. The main session writes the code; quality judgments and the final decision stay there. Targeted lookups in one file you simply do yourself.
