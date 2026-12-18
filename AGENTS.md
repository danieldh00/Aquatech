# AGENTS.md — AquaTech Hub

Short entry point for AI agents. Details: `CLAUDE.md` (full working memory per area), `README.md` (overview), `hub/DOCS.md`.
**One source for the rules:** if both files say something, `CLAUDE.md` wins; this file is the quick map.

**The old app (`hub/`) is frozen (Daniël 2026-12-14, hard rule).** Nothing new is built in `hub/` anymore: no features, no fixes, also not for meldingen (TAK) or tasks from the hourly runs. All work goes into the new stack (`backend/` Laravel + `frontend/` Vue). `hub/` only changes for the cutover or a fallback, with the owner's explicit OK, until it is removed; the one exception is the server-task list (`hub/backend/src/platform/host-tasks.js` + its test, with `deploy/apps01/pve/servertaken.sh`) and the Node webshop storefront (`hub/backend/src/webshop/storefront*` + its shop tests, Daniël 2026-12-14, until the storefront moves to the new stack). The guard hook enforces this via `docs/omzetting/bevroren.json` (domain "oude app (alles)"). A melding that only exists in the old app: rebuild it in the new stack, or reject it with that reason.

**Hourly run builds dashboard items itself (Daniël 2026-12-14, hard rule).** Dashboard items (meldingen and tasks) are picked up one at a time, at most one per hour, by the hourly run; no separate threads for them (max 1 thread total). Big approved meldingen go in order TAK-0045, 0040, 0041, 0043, 0042, 0044 (TAK-0034/0035/0036 stay parked), one PR-sized slice per run; the next run continues the same melding until it is done.

**Searching:** `hub/` is frozen reference. Do not Grep/Glob it by default (only for porting behaviour, the storefront `hub/backend/src/webshop/storefront*`, shop tests or `host-tasks.js`). Search `backend/`, `frontend/`, `docs/features/` first. Graphify omits `hub/` except the storefront; set `GRAPHIFY_HUB=1` for porting work.

## What this is
AquaTech Hub: multitenant SaaS for irrigation experts, built from modules (dashboard → modules, e.g. Beregeningsplanner, offertes, werkorders, planning, facturen, artikelen/voorraad/inkoop, klanten, portaal, orderpick, webshop).
Webshop = `/` (root), the app = `/app/` (dashboard, modules, `/app/api`). Runs as a plain web server in Docker (port 3300); nothing depends on Home Assistant. **UI text stays in Dutch.** Code comments and docs: English from 2026-12-13 (see *Language policy* in `CLAUDE.md`).

## Codebase map
**Live stack (work here):** `backend/` Laravel (`app/Domains/<topic>/`, migrations `database/migrations/NNNN_*.php`, tests `tests/`), `frontend/` Vue 3 SPA + SSR shop, `ops/` containers and servertaken (`ops/servertaken/`), `docs/ARCHITECTUUR-NIEUW.md`, `docs/features/`, `docs/stand/` (status per PR), `docs/adr/`. Rules per folder: `backend/CLAUDE.md`, `frontend/CLAUDE.md`, `ops/CLAUDE.md`. What still ties the repo to `hub/`: `docs/hub-verwijderen-blokkades.md`.

**Old app (frozen reference, table below):**
| Path | Contents |
|---|---|
| `hub/backend/src/server.js` | Express app, route assembly, `identify()`, CSP (platform-admin routes `/api/platform` live in `platform/platform-routes.js`) |
| `hub/backend/src/<topic>/` | `database/` (db.js, migrations in pgschema.js `PG_MIGRATIONS`), `beveiliging/`, `platform/` (store, settings, roles, mail, news, monitoring, backups), `beregening/`, `verkoop/` (quotes, invoices, customers, Visma), `webshop/`, `uitvoering/` (work orders, planning, portal), `artikelen/` (stock, purchasing, price factor), `mcp/` (AI connector), `paginas/` (HTML filled in by the server) |
| `hub/backend/test/` | `node --test`; shared helpers in `test/helpers/` (`http-client.js`, fakes for Mollie/PDOK/VIES/captcha/Google) |
| `hub/backend/tools/` | `codestyle.js`, `tenant-filter.js`, `release-notes.js`, baselines |
| `hub/frontend/<module>/` | one folder per module with its own `index.html`; shared code in `shared/`; module registry `dashboard/modules.js`; rights `shared/roles.js` |
| `deploy/apps01/` | server scripts (update.sh, systemd timers, `pve/db-local.sh`, compose files) |
| `changes/` | release-notes fragments (see `changes/README.md`) |
| `.github/workflows/` | `ci.yml` (hub/), `app-ci.yml`, `e2e.yml`, `guards.yml`, `semgrep.yml`, `images.yml` (new stack), `version.yml`, `release.yml`, `claude-review.yml` |

Each area has a short `CLAUDE.md` with only that folder's rules (`hub/backend/src/{webshop,artikelen,verkoop,uitvoering,beregening,platform,mcp}/` and `hub/frontend/`); read the one for the folder you work in instead of the big root `CLAUDE.md`.

New migration: add only in `PG_MIGRATIONS` (pgschema.js); migrations are positional, so take the next free number on `master`. New module: folder under `frontend/`, a line in `modules.js`, loads `dashboard/modules.js` and then `shared/sidebar.js`.

## Commands
```sh
cd hub/backend && npm install
DATABASE_URL=postgres://… DATA_DIR=/tmp/bp PORT=3300 node src/server.js   # http://localhost:3300/app/ → first admin
TEST_DATABASE_URL=postgres://… npm test            # node --test against PostgreSQL (required; CI: test-postgres)
npm run codestyle                                  # names + doc blocks
npm run tenant-filter                              # tenant_id filter in queries
npm run typecheck                                  # // @ts-check + tsc --noEmit (stepwise; list in tools/typecheck-baseline.json)
npm run row-types                                  # regenerate src/database/row-types.js after a migration (TEST_DATABASE_URL)
kill $(lsof -ti tcp:3300)                          # stop test server (never pkill -f)
cd tests/layout && npm ci && node layout-check.js  # layout of all screens at 1440 and 375 px (CI: layout.yml; needs TEST_DATABASE_URL)
```
Docker is not available in the cloud sandbox. There is no separate linter; `codestyle`, `tenant-filter` and the type check are part of `npm test`; new backend files get `// @ts-check` immediately (see CLAUDE.md, *Typecontrole*).

## New stack (migration)
AquaTech Hub is being migrated step by step from `hub/` (Node/Express) to a new stack in the same repo. Plan and rules: `docs/OMZETTING.md`; decisions: `docs/adr/0010` to `0019`.

| Path | Contents |
|---|---|
| `backend/` | Laravel JSON API, one folder per domain in `app/Domains/<Topic>/`; rules in `backend/CLAUDE.md` |
| `frontend/` | Vue 3 + TypeScript SPA (`src/api/`, `src/views/`, `src/components/`, `src/router/`); rules in `frontend/CLAUDE.md` |
| `ops/` | rollout and server tasks of the new stack (`ops/servertaken/`) |
| `docs/omzetting/` | `migratienummers.md` (number range per domain), `bevroren.json` (domains that no longer change in `hub/`) |
| `docs/stand/` | one status file per PR |
| `scripts/omzetting/` | helper scripts for the migration |

When you work in `hub/` and add or remove a route or table, run `node scripts/omzetting/inventaris.mjs --update` and commit `docs/omzetting/inventaris.json` (CI checks this).

```sh
cd backend && php artisan test && vendor/bin/phpstan analyse && vendor/bin/pint --test
cd frontend && npm test && npm run type-check && npm run lint
node --test ".claude/hooks/*.test.mjs" ".claude/hooks/__tests__/*.test.mjs"   # all guardrail tests
```

- **Skills per stack**: new stack = `/nieuwe-migratie`, `/nieuwe-route`, `/nieuw-scherm`, `/servertaak`, `/pr-afronden` and subagent `design`; `hub/` = `/migratie-toevoegen`, `/route-toevoegen`, `/servertaak-toevoegen`, `/pr-voorbereiden`, `/layout-controleren`. Subagents `map`, `callers` and `tests` know both.
- **Extra guardrails** (`.claude/hooks/rules/`, one rule per file with a test in `.claude/hooks/__tests__/`): `frozen-domain` (a domain in `docs/omzetting/bevroren.json` no longer changes in `hub/`: build it in `backend/`/`frontend/` or coordinate first), `applied-migrations` (a migration in `backend/database/migrations/` that is on `master` never changes), `version-files-new-stack` (no manual version, tag, release, `VERSION` or `CHANGELOG.md`) and `server-commands` (no loose server commands). After a change, `lint-file.mjs` runs ESLint (`frontend/`) or Pint (`backend/`) on that one file and never blocks.
- In the new stack: every domain table has `tenant_id` and the model uses `BelongsToTenant`; ids are `uuid`, times `timestamptz`, money in cents. The rules "no Vue" and "plain script tags" apply to `hub/` only.
- `.githooks/pre-push` (refuses a push to `master`, quickly runs ESLint/Pint on changed files) is not enabled automatically: `git config core.hooksPath .githooks`.

## Workflow and PRs
- General workflow: `docs/WERKWIJZE.md` (project-independent); AquaTech context: `docs/AQUATECH-CONTEXT.md`. **Whoever changes the workflow updates `docs/WERKWIJZE.md` in the same PR** (the copy in the project files, `werkwijze/WERKWIJZE.md`, is kept in sync by the coordinator).
- Never work directly on `master`. Branch fresh from `origin/master` (`feature/<name>` or `claude/<name>`), small PRs, one topic per PR.
- `docs/features/` has one short file per existing feature. Check it before building something, and add or update the file in the same PR as the feature.
- Order: change → `npm test` → `changes/<name>.md` (if `hub/` changes) → update `README.md` for features/setup → push → PR → CI green + mandatory **Claude code review** and **Claude security review** → fix findings before auto-merge.
- **Never touch the version, `CHANGELOG.md` or `frontend/nieuws/releases.js` yourself**; `release.yml` does that after the merge. Docs/CI with no effect only: PR label `geen-releasenotes`. Only exception: adding a forgotten audience (`for: [...]`) to an existing item in `releases.js` is allowed in a PR (`audienceOnlyChange`); existing audiences, text, versions and new items stay refused.
- No model names/IDs in commits, PRs, code or docs. No secrets in repo or chat.
- **Guardrails (hooks)**: `.claude/settings.json` + `.claude/hooks/guard.mjs` block, among others: touching version/CHANGELOG/releases.js, SQLite, Vue, `SELECT *`, CDN, admin-merge, `pkill -f`, working on `master`, force-push, raw GitHub URL without SHA, secrets and model names. A hook message is not a malfunction: change your approach. Rules: `.claude/hooks/rules.mjs`; test: `node --test .claude/hooks/*.test.mjs`. `post-edit.mjs` runs the codestyle check on that one file after every change. Fixed procedures are skills in `.claude/skills/` (`servertaak-toevoegen`, `migratie-toevoegen`, `pr-voorbereiden`).

## Server tasks (host tasks)
If Daniël must do something on the server after a PR (rerun a server script, install a unit), **never give him a loose command in chat**. Add a numbered task:
1. `HOST_TASKS` in `hub/backend/src/platform/host-tasks.js`: new id `NNN-short-name` (sequence number at the front; an existing id never changes), title, explanation, `addedAt`.
2. In `deploy/apps01/pve/servertaken.sh`: the same id in `HOST_TASK_IDS` and a function `hosttask_NNN_short_name` (idempotent; fetch files at `$TASKS_REF` via `fetch_task_file`).
3. Done: the task shows in Beheer > Systeem > Updates (checklist, also in the dashboard block Openstaande taken) and Daniël runs the one fixed command (`HOST_COMMAND`, on the PVE host as root; he uses `APPS01_SSH=daniel@apps01` + sudo). The server ticks off successful tasks (`update/status/host-tasks.json`). `test/host-tasks.test.js` keeps the app list and the script equal.

## Code conventions
- Descriptive names (no one-letter names except `i`/`j`/`x`/`y`, no cryptic abbreviations) and a `/** … */` block at every function; a file starts with a header comment. Enforced by `test/codestyle.test.js`. Language of new comments: English (existing Dutch comments stay until the file is touched).
- Backend: no `SELECT *`/`t.*`, no N+1, every query on a table with `tenant_id` filters on it, parameters always via `?`. SQL is PostgreSQL (there is no other database).
- Frontend: plain `<script>` tags, all URLs **relative**, no CDN (vendor locally), colors via `--at-*` variables, scripts/CSS with `?v=<version>`.
- Rights on the server with `requireRight(right)`; tests for every new route: other tenant → 404, missing right → 403. Every public or expensive endpoint gets a limit (`createRateLimiter`).
- Tests required, edge cases too; unit + PostgreSQL.
- UI neatly aligned at 1440 and 375 px (shared classes in `shared/layout.css`); check via DOM/CSS, no screenshots.
- Exports always **Excel (.xlsx)**, never CSV unless explicitly asked.

## Business rules to remember
- **Price order**: price factor article > preferred supplier > deepest category > default, then rounding. Business category discount comes on top; wholesale = highest of tier, customer and category (not summed); consumers never get category discount. Use `PriceFactor.priceFrom`/`roundPrice`, `priceBusiness`/`priceCart`.
- Change stock only via `stock.book`; purchase receipt via `purchaseOrders.receive`.
- Every tenant uses its **own AI key**; never a Claude subscription or setup token for AI in the app.
- The webshop is **not live yet**: do not let it be indexed (noindex/no web address/sitemap) until go-live. No hidden text for bots (cloaking).
- A setting that drives an external system gets `liveOnly: true`. A new public form gets a captcha action and a limit.
- Never tokens or secrets in logs, audit or frontend.

- **Graphify**: for searching code (`graphify def|callers|importers|outline|query`) the SessionStart hook builds `graphify-out/` (do not commit) and `graphify-guard.sh` points you to the graph on Grep/Read; docs: `graphify section "<heading>"`; see `CLAUDE.md`, section Graphify.

## Deploy in brief
A push to master starts `release.yml` after a 10 min wait (merges in that window share one release; a 30 min cron and manual run are the safety net). It gives all pending fragments a version and builds the image `ghcr.io/danieldh00/aquatech:<version>` (+ `:latest`); on the server a timer (`deploy/apps01/update.sh`, ~15 min, with rollback) rolls it out. Database: own PostgreSQL container next to the app (`deploy/apps01/pve/db-local.sh`), Supabase only as fallback. PostgreSQL is the only database. Scripts for the admin run **from the Proxmox host** (via `pct exec`/`qm guest exec`/ssh to the guest). Time zone Europe/Amsterdam.

## Zuinig werken (economical working, fixed workflow, decision Daniël 2026-11-16)
1. **Targeted task**: read only the named files and their direct dependencies; no broad greps; subagents and parallel agents may work on different files (see point 8). `CLAUDE.md` is large: search it in a targeted way (e.g. "Prijsfactor", "Orderpick") instead of reading the whole file.
2. **Reviews cost per run**: every PR to `master` gets a full Claude code review and security review; there is no skip for docs, tests or version bumps. Draft PRs are not reviewed: work in a **draft PR** and mark it *ready for review* only when the work is done, so the reviews do not run on every push. A new push cancels a running review (`cancel-in-progress`).
3. **Locally run only the touched tests first** (`node --test test/<file>.test.js`), then push to CI; that saves rounds of push, fail and fix.
4. **Small PRs**: one bounded part per PR; big items are split.
5. **Stop right after the merge**: no extra summaries or verification rounds unless Daniël asks.
6. **Simple jobs** (text, release notes, small fixes) may use a lighter model.
7. Keep project memory compact: no lists of finished PR numbers.
8. **Scouts for search and tests** (`.claude/agents/`, model Haiku): broad repo search (`map`), finding callers (`callers`) and running tests (`tests`) go through these subagents, so the main session stays small. The main session writes the code; quality judgments and the final decision stay there. Targeted lookups in one file you simply do yourself.
