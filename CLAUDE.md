# AquaTech Hub — working memory

> **Stack = `backend/` (Laravel JSON API + Inertia SSR shop) + `frontend/` (Vue 3 SPA under `/app/`, Vue shop pages) + `ops/` (Docker images, compose, servertaken).** Read `AGENTS.md` (map, commands, core rules) and the short `backend/CLAUDE.md`, `frontend/CLAUDE.md`, `ops/CLAUDE.md` first; architecture: `docs/ARCHITECTUUR-NIEUW.md`. On conflict this file wins.

> **The old app is gone (Melding: TAK-0201, Daniël 2026-12-18).** `hub/` (Node/Express app and Node webshop) was removed from the repository and its container from the server (servertaak 034). Old behaviour, when you need it as reference, is in git history: `git show 8ab44b2cb104:hub/<path>` (last master commit with `hub/`). The old database schema `aquatech` is dropped by servertaak 0014 (host task 035) after a verified final dump (Melding: TAK-0205); the take-over code was removed in TAK-0203. Never rebuild anything in a `hub/` folder.

> **Feature docs:** `docs/features/` has one short file per existing feature. Check it before building something, and add or update the file in the same PR as the feature.

> **Decisions and runbooks:** short decision dossiers in `docs/adr/` (a new decision gets an ADR, skill `/adr-toevoegen`); status per PR in `docs/stand/`; runbooks in `docs/` and `ops/README.md`.

> **Workflow and context:** the general workflow is in `docs/WERKWIJZE.md`; the AquaTech-specific context (product, price rules, environment) in `docs/AQUATECH-CONTEXT.md`.

## Language policy (Daniël 2026-12-13, token efficiency)

- Work internally in English: reasoning, plans, task lists, tool calls, subagent prompts, thread briefs, handoffs, summaries, memory/notes, code comments, commit messages, runbooks and project knowledge files.
- Reply to Daniël in Dutch, tersely (Daniël 2026-12-16).
- Client-facing output stays Dutch: app UI text, TAK-melding and dashboard-task comments, emails/Teams messages to clients or colleagues, user-facing script output.
- Never translate proper nouns, product names, paths, UI labels, menu paths (e.g. "Beheer > Koppelingen"), terms like ARTIKELGROEP/SUBARTIKELEN, or quoted error messages.
- Translate an internal Dutch file to English whenever you touch it. Existing Dutch code comments stay until their file is touched; new comments are English.

## Release notes and version

- A PR never edits `VERSION`, `CHANGELOG.md` or `backend/resources/releases/releases.js`. Every PR that changes the app adds one fragment `changes/<name>.md` (format: `changes/README.md`); docs/CI-only PRs get the label `geen-releasenotes`.
- After the merge `release.yml` runs `scripts/release/release-notes.js`: next version (patch + 1), updates the three files, removes the fragment and commits to master with `[skip ci]`. `version.yml` (`version-must-increase`) checks the PR. The app reads the news and its version (`/api/health`) from `releases.js`.
- Images: `images.yml` builds `aquatech-app` and `aquatech-web` on every push; it publishes (`:<sha>` + the channel tag) every `develop` push, and on `master` the run after the version commit or a push without `changes/` fragments; the server pulls them with servertaak 0002 (`hub-prod-bijwerken.timer`).

## Meldingen van gebruikers (user reports)
Reports (bugs and wishes, code TAK-xxx) do not come from the admin but from colleagues who phrase things functionally and sometimes vaguely. Before building, these rules apply:
- **Translate first, then build:** turn every report into a technical task and walk the decision ladder. A wish is a problem, not a design: solve it within the existing structure, not literally as asked.
- **Does it exist already?** Then that goes back as a reaction to the report (where and how it works) and the report is rejected with that reason. Nothing is built.
- **Reject or proceed:** conflicts with the project rules (price rules, security, SaaS hold, Vue, own bookkeeping/CRM/HR, promoting pickup) = reject with reason, or put to the admin. If it touches a migration, a core file or a new module, a short spec comes first.
- **Small and targeted:** no rebuild or refactor because of a report. One report, or a bundle of related reports, per PR.
- **A bug always with a test:** first a test that shows the bug, then the fix.
- **Visual:** a new screen or other look first gets mockup options on the report; build after approval.
- **Repo hygiene:** in PRs, commits and code only `Melding: TAK-xxxx`, never names, customer data or screenshots.
- **Hooks:** the hard bans (no new dependency, never `releases.js`) stay enforced by the guard hooks.

## Beslisladder vóór nieuwe code (decision ladder, against overbuilding, decision Daniël 2026-11-27)
Walk this ladder before writing new code and stop at the first step that solves it:
1. **Must it exist?** Does the task really ask for it? If not: do not build and say so.
2. **Does it exist in the codebase already?** Search first (map in `AGENTS.md`, `map` scout) and reuse or extend; no second copy.
3. **Can the standard library do it?** No own helper for what is built in.
4. **Can the platform or browser do it natively?** (database, HTML/CSS, Web APIs) No script for what CSS or the database can do.
5. **Can an already installed dependency do it?** Use what is there.
6. **Only then a minimal new change**, as small and simple as possible. No new dependency without a clear reason, which goes in the PR description.

Simplicity is not code golf: names, comments and readability stay per the code style. No speculative options, abstractions or settings "for later".


## Server work

Daniël never gets a loose server command. Server work is a script in `ops/servertaken/` (skill `/servertaak`) plus a numbered task in the fixed command `deploy/apps01/pve/servertaken.sh` (skill `/servertaak-toevoegen`); for the VPS in `deploy/vps/servertaken.sh` + `backend/resources/servertaken/vps.txt`. Raw GitHub files always at a fixed commit SHA. Never `pkill -f` in the cloud sandbox; stop a process by its PID.

## Graphify (code graph for threads, decision Daniël 2026-12-11)
Exception to "no third-party tools": Graphify (`graphifyy`, pinned version in `.claude/hooks/graphify-start.sh`) builds a knowledge graph of the code. It runs only as a session aid (SessionStart hook, ~25 s, no model, no key; the install fetches uv and graphifyy from PyPI, pinned version, no hash check; the hook skips CI (`GITHUB_ACTIONS`)); it is not in the image or the app.
- `graphify def NAME`, `graphify callers NAME`, `graphify importers FILE`, `graphify outline FILE`, `graphify query "question"` give file:line without broad greps. A `graph-miss` or empty answer: fall back to `rg`.
- `graphify-out/` is in `.gitignore` and never committed (9.7 MB per version, rebuilds in ~12 s). After big changes: `graphify update .`.
- **Steering**: `.claude/hooks/graphify-guard.sh` (PreToolUse on Bash|Grep and Read|Glob, plus SessionStart `compact`) gives a hint with the graph hits on a search (`graphify hook-guard`). Only a hint, never blocks and runs next to `guard.mjs` (a deny wins there); silent without graph or in CI. Test: `.claude/hooks/graphify-guard.test.mjs`. No `graphify claude install` (it writes an absolute path and its own CLAUDE.md section).
- **Docs**: `.md` is structurally in the graph (without model); `graphify section "<heading>"` prints one section instead of the whole file (works only on real headings `#`, not on bold bullets). Paid extraction (`graphify extract`) only after Daniël's OK.
- **Measurement** (2026-12-11, `graphify/meting-2026-12-11.xlsx` in the project files): ≈95% less context output over 7 representative search tasks; `importers` is a tie.

## External search and research: Firecrawl
- Use the Firecrawl connector by default for external data and research: web search, reading pages, structured data (Alexandria), developer docs, papers and legislation. So not WebSearch, WebFetch or the `web-fetch` agent.
- If the Firecrawl tools are deferred, load them first with ToolSearch (query `firecrawl`). Pass the same instruction to subagents that search externally.
- Fall back to other web tools only when Firecrawl is missing, fails or does not fit (page behind a login, local page). Say so in one line.
- Never put customer names, personal data, internal hostnames or secrets in queries or in `objective`.
