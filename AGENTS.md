# AGENTS.md — AquaTech Hub

Map, commands, guardrails, server tasks and deploy. `CLAUDE.md` holds the working memory and wins on conflict; `docs/WERKWIJZE.md` has the workflow, `docs/AQUATECH-CONTEXT.md` the business rules and environments.

## What this is
AquaTech Hub: multitenant SaaS for irrigation experts, built from modules (dashboard, Beregeningsplanner, offertes, werkorders, planning, facturen, artikelen/voorraad/inkoop, klanten, portaal, orderpick, PWA, webshop, Aquatechservice).
Webshop = `/` (Laravel + Inertia SSR with Vue pages), the app = `/app/` (Vue SPA, API under `/api/`). The website aquatechservice.nl comes from the same containers on its own address (`docs/features/website.md`).

## Codebase map
| Path | Contents |
|---|---|
| `backend/` | Laravel JSON API and the pages of shop (`routes/shop.php`) and website (`routes/website.php`), one folder per domain in `app/Domains/<Topic>/`, migrations `database/migrations/NNNN_*.php`, tests `tests/`; rules in `backend/CLAUDE.md` |
| `frontend/` | Vue 3 + TypeScript SPA (`src/api/`, `src/views/`, `src/components/`, `src/router/`), the shop pages (`src/shop/`), the website (`src/website/`) and the shared page builder (`src/page-builder/`); rules in `frontend/CLAUDE.md` |
| `ops/` | Docker images (app, web, edge), compose files, servertaken `ops/servertaken/` with tests; rules in `ops/CLAUDE.md`, runbook `ops/README.md` |
| `deploy/apps01/` | host scripts on apps01 for the database container, backups, WAL and the fixed server command `pve/servertaken.sh`; the gate through which Claude starts server tasks (`poort/`); tests in `deploy/apps01/tests/` |
| `deploy/vps/` | the fixed server command of the VPS (`servertaken.sh`); test in `ops/servertaken/tests/vps-servertaken.test.sh` |
| `scripts/release/` | `release-notes.js` (fragments to version and news), `release-gate.js` (what may go to `master`), `migration-numbers.js` |
| `changes/` | release-notes fragments (see `changes/README.md`) |
| `docs/` | `features/` (one file per feature), `adr/`, `stand/` (status per PR), `omzetting/` (conversion records, frozen) |
| `tests/smoke/` | Playwright smoke tests against the live site (`rooktests.yml`) |
| `.github/workflows/` | `app-ci.yml`, `e2e.yml`, `guards.yml`, `semgrep.yml`, `images.yml`, `security.yml`, `version.yml`, `release.yml`, `rooktests.yml`, `claude-review.yml`, `codeql.yml`, `pakketten.yml`, `ghcr-opruimen.yml` |

## Commands
```sh
cd backend && php artisan test && php -d memory_limit=3G vendor/bin/phpstan analyse && vendor/bin/pint --test
cd frontend && npm test && npm run type-check && npm run lint
node --test deploy/apps01/tests/*.test.js scripts/release/*.test.js   # host scripts and release tooling
for t in ops/servertaken/tests/*.test.sh; do bash "$t" </dev/null; done # servertaken
node --test ".claude/hooks/*.test.mjs" ".claude/hooks/__tests__/*.test.mjs"   # guardrail tests
```
PostgreSQL is the only database (also in tests). Docker in the cloud sandbox: start `dockerd` yourself first.

- **Skills**: `/nieuwe-migratie`, `/nieuwe-route`, `/nieuw-scherm`, `/servertaak`, `/servertaak-toevoegen`, `/pr-afronden`, `/adr-toevoegen`, `/pariteit-check`, `/structuurcheck`; subagents `design`, `tenancy-reviewer`, `map`, `callers`, `tests`.
- **Guardrails** (`.claude/settings.json`, `.claude/hooks/guard.mjs`, one rule per file in `.claude/hooks/rules/`): `applied-migrations` (a migration on `master` never changes), `version-files-new-stack` (no manual `VERSION` or `CHANGELOG.md`), `server-commands` (no loose server commands), plus admin-merge, `pkill -f`, working on `master`, force-push, raw GitHub URL without SHA, secrets and model names. A hook message is not a malfunction: change your approach. `lint-file.mjs` runs ESLint (`frontend/`) or Pint (`backend/`) on a changed file.
- `.githooks/pre-push` refuses a push to `master` and quickly checks changed files (ESLint, Pint, PHPStan). The SessionStart hook enables it; in another clone: `git config core.hooksPath .githooks`.

## Workflow and PRs
- Branch fresh from `origin/develop` (`claude/<name>`), PR base `develop`, never work on `master` or `develop` itself. One PR per builder thread; workflow-file changes in their own PR, which Daniël merges.
- Order: change → touched tests → `changes/<name>.md` → `docs/stand/` file → push → PR → CI green + mandatory **Claude code review** and **Claude security review** → fix findings → auto-merge. Steps: skill `/pr-afronden`.
- No model names/IDs in commits, PRs, code or docs. No secrets in repo, chat, logs, audit log or frontend.
- **Whoever changes the workflow updates `docs/WERKWIJZE.md` in the same PR.**

## Server tasks
Daniël does not run server tasks himself any more (Daniël 2027-01-02): Claude starts them through the gate, with the connector `servertaken` (ADR 0197, ADR 0199, `docs/features/server-tasks-by-claude.md`). So new server work is a numbered task that the gate can start: no questions on the terminal, no secret to type.

| Server | Where the task goes | Which commits the gate takes | When his yes is needed |
|---|---|---|---|
| apps01 | `deploy/apps01/pve/servertaken.sh` | merged into `develop` with both reviews passed | every task that is not in `deploy/apps01/pve/zonder-akkoord.txt` |
| VPS (`server: vps`), `hub-test` and `hub-prod` | `backend/resources/servertaken/vps.txt` + `deploy/vps/servertaken.sh` | merged into `master` (a release) | always, per task and per stack |
| VPS, `wpshop` (the old WordPress shop) | fixed jobs in `deploy/apps01/poort/projecten-vps.json` | merged into `develop` | always |

- Order: `open_tasks`, `start_open_tasks` or, after his yes in the chat, `start_tasks_after_owner_approval`, then `read_run` until it ended. Report the result, also a failure. Make one call at a time: the connector refuses several at once.
- Ask for the yes in plain words: what it deletes or changes for good, and what visitors notice. On the VPS do `hub-test` first, look at `server_status`, then `hub-prod`.
- A refusal of the gate is final; do not look for a way around it.
- Daniël still does himself: installing or renewing the gate (`deploy/apps01/poort/README.md`), a job that asks for a secret, and on the VPS a job that deletes for good. The fixed commands on the Proxmox host and the VPS stay as the fallback when the gate is down. Give such a command complete, at a fixed commit SHA.

## Deploy in brief
- Every push to `master` and `develop` builds `aquatech-app` and `aquatech-web` (`images.yml`, Trivy-scanned). Published (`:<sha>` + the channel tag, signed): every `develop` push, and on `master` the run after the version commit or a push without `changes/` fragments. `release.yml` turns the fragments into the version and news.
- A stack looks for new images every 15 minutes with servertaak 0002: backup and migration dry run first, then the new version next to the running one, back on a failed start. Which stack follows which branch: `docs/AQUATECH-CONTEXT.md`, *Environments*.
- New images come by themselves; changed server files (`ops/`, `deploy/`) only with a server task.
- On apps01 the database runs in the container `aquatech-postgres` (schema `hub`), on the VPS every stack has its own. Daily encrypted backups and WAL archiving on both. Time zone Europe/Amsterdam.

## Zuinig werken (economical working, Daniël 2026-11-16)
1. **Read what the task needs**: the named files and their direct dependencies. Search with Graphify first (`CLAUDE.md`, *Graphify*).
2. **Reviews cost per run**, also for docs and tests: work in a **draft PR** (not reviewed; both review checks stay red until a review has run) and mark it *ready for review* when the work is done. A new push cancels a running review.
3. **Run the touched tests locally first** (`php artisan test --filter`, `npx vitest run <file>`), then push to CI. After a failure, rerun only what failed.
4. **Stop after the merge** and the status change of the meldingen: no extra summaries or verification rounds unless Daniël asks.
5. **Simple jobs** (text, release notes, small fixes) may use a lighter model.
6. **Scouts** (`.claude/agents/`, light model) keep the main session small: `map` for a broad search over many files, `callers` before changing something that is used widely, `tests` for a run with much output. Look something up in a known file yourself. The main session writes the code and makes the decisions.
