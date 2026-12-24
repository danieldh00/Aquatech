# Working method (project-independent)

General agreements for working with Claude in a project with a coordinator and threads. Contains no product knowledge: that lives per project in its own context file.

**Maintenance:** whoever changes the working method updates this file in the same PR. The copy in the project files (`werkwijze/WERKWIJZE.md`) stays equal to this version.

## Language policy (Daniël 2026-12-13, token efficiency)
- Work internally in English: reasoning, plans, task lists, tool calls, subagent prompts, thread briefs, handoffs, summaries, memory/notes, code comments, commit messages, runbooks and project knowledge files.
- Reply to the user in English, tersely, even when they write in another language.
- Exception: client- and user-facing output stays in the user's/clients' language (Dutch for AquaTech): app UI text, TAK-melding and dashboard-task comments, emails/Teams messages to clients or colleagues, user-facing script output.
- Never translate proper nouns, product names, mailbox/group names, paths, UI labels, menu paths or quoted error messages.
- Translate an internal file that is still in another language when you touch it.

## How to start a new project
1. **Claude Code on a repo:** copy this file to `docs/WERKWIJZE.md` in the new repo and make `CLAUDE.md` from `CLAUDE-sjabloon.md` (Claude Code reads it automatically and points to this file).
2. **Claude project (claude.ai) or other environment:** paste the contents of this file into the project instructions, followed by the project context from step 3.
3. **Fill in per project** (this file deliberately does not contain it):
   - repo (name, main branch, where the application lives) and CI/review rules;
   - environment: hosting, database, deploy, server access and who may run what on the server;
   - house style (colors, logo) and language/time zone of the user;
   - product, audience and what is never built;
   - business rules the code must know (prices, rights, processes);
   - personal preferences of the user (see *Default preferences*).
4. Keep project knowledge out of this file so it can be reused unchanged. Improvements to the working method itself do go here.

## Communication
- Short and businesslike; times in the user's time zone.
- Name items by name, not only by number.
- UX: as few actions as possible for the user; automate in the background.
- A reply starts with the outcome or the question; no report of the work around it.

## Coordinator and threads
- One thread per task. The coordinator talks to the user, threads execute.
- A task for a thread is a structured brief: **Goal, What, Where** (files/paths), **Rules**, **Done when**, **Method**. Targeted and small; no broad exploration.
- A thread stops after the merge. Follow-up questions go to the still-open thread, not a new one.
- **Hard rule: prevent merge conflicts.**
  - At most 3 code threads at once, each in its own part of the code, and never two in the same file.
  - A thread that touches a migration or a shared core file works alone (no other code threads next to it).
  - New code requests wait in the queue until there is room; research requests without code may run in parallel.
  - Rebase right before the merge; migrations are positional (see *Code and PRs*).
  - Split big files only when nothing else is running.
- Bundle updates: not a message at every step, but at a result, blocker or question.
- Big item: a short spec first, then build.
- Bundle small tasks in one thread.
- **Chat asks become a melding (Daniël 2026-12-18 14:52).** Every code request in the project chat is filed as a melding on the dashboard (skill `melding-maken`) and built by the hourly run, not in its own thread. Exception: urgent work (production down or broken, security, data loss, or the user says urgent) gets its own thread right away. Questions, lookups and mockups stay direct. Reason: CI must not overflow; one PR per builder thread.
- **One PR per builder thread.** A builder thread bundles all its meldingen and tasks in one PR and keeps pushing follow-up work into it. Workflow-file changes (`.github/workflows`) go in a separate PR that the user merges.

## User reports
Reports (bugs and wishes, code TAK-xxxx) do not come from the admin but from colleagues who phrase things functionally and sometimes vaguely. Before building, these rules apply:
- **Translate first, then build:** turn every report into a technical task and walk the decision ladder. A wish is a problem, not a design: solve it within the existing structure, not literally as asked.
- **Does it exist already?** Then that goes back as a reaction to the report (where and how it works) and the report is rejected with that reason. Nothing is built.
- **Reject or proceed:** conflicts with the project rules (price rules, security, SaaS hold, Vue, own bookkeeping/CRM/HR, promoting pickup) = reject with reason, or put to the admin. If it touches a migration, a core file or a new module, a short spec comes first.
- **Small and targeted:** no rebuild or refactor because of a report. One report, or a bundle of related reports, per PR.
- **A bug always with a test:** first a test that shows the bug, then the fix.
- **Visual:** a new screen or other look first gets mockup options on the report; build after approval.
- **Public repo:** in PRs, commits and code only `Melding: TAK-xxxx`, never names, customer data or screenshots.
- **Hooks:** the hard bans (no new dependency, never `releases.js`) stay enforced by the guard hooks.

## Do not wait
- Park what waits on the user and continue with the rest.
- If a step can be undone, do it and report it. Only irreversible steps (production, bulk delete, message to the outside) wait for a go.

## Model choice and usage
- Default Sonnet; a lighter model (Haiku) for simple search, text and small fixes.
- Search, finding callers and running tests go through small scouts, so the main session stays small; the main session writes the code and decides.
- Locally run only the touched tests first; then push. Repeat a failing run only for what failed.
- Work in a draft PR and mark it ready only when it is done.

## Code and PRs
- Never directly on the main branch; branch fresh from the main branch.
- **Branches `develop` and `master`** (Daniël 2026-12-22, ADR 0167): builder PRs target `develop` (branch fresh from `develop`); once every change is approved, one release PR brings `develop` to `master` (next bullet). `develop` runs on the development environment (apps01, test data via `testdata:vullen`), `master` on the VPS (staging, later production). `release.yml` runs on `master` only (the admin push token never runs on `develop`): fragments collect on `develop` and are bumped on `master` after the `develop` -> `master` merge.
- **Testing and release** (Daniël 2026-12-22, ADR 0169, runbook `docs/release-develop-master.md`): after the merge into `develop` the builder sets the melding to "te testen" with test instructions and a link, not to done. The approval of the tester alone is enough, and so is Claude's for what it tested completely (below). The hourly run runs `scripts/release/release-gate.js`: it opens one release PR from a frozen branch, auto-merge with a merge commit, with everything on `develop` up to the oldest melding that is not approved after its last change; newer work waits (TAK-0375). So test the oldest melding first. Required checks and both Claude reviews stay mandatory; the release PR then merges by itself, also with workflow files in it (Daniël 2026-12-22). The hourly run may push only `release/*` branches, only with approved changes. Done = released to `master`, with the version. Rejected, or not good for more than 1 working day: revert it from `develop`. Every PR names its meldingen on a `Melding:` line; without it the gate sees technical work and does not wait for a test. A fix because the test failed keeps the TAK code; any other later work on merged code (review finding, leftover, extra wish) gets a new one, else it ties releases together.
- **Test first, in a sandbox** (Daniël 2026-12-23): before a melding goes to "te testen", Claude runs its test steps itself in its own sandbox: the app built from the branch or from `develop`, an own PostgreSQL database, the test data (`TESTDATA=aan`, `php artisan testdata:vullen`), own test accounts and headless Chromium. Not in the user's own browser and not on apps01. The needed modules and settings are on, and the result is compared with what the reporter asked. The comment on the melding says what was tested, where, and that it works, and mentions the tester (dashboard only, never on GitHub). What a sandbox cannot show (a real mail, a payment, a phone) stays in the steps for the tester. Stop the sandbox backend on port 8000 before a mocked e2e run: the preview server passes unmocked addresses on to it.
- **Claude may approve what it tested completely** (Daniël 2026-12-23): Claude may press Akkoord in the dashboard for a melding of which it tested every part and saw it working; the comment says so. A part that could not be tested, or does not work, waits for the tester. A rejection by the tester stands.
- **Test data moves with features** (ADR 0167): a PR that adds something a tester needs data for (table, status, flow) extends `backend/app/Domains/TestData/TestDataSet.php` in the same PR.
- **A guide with every new feature** (Daniël 2026-12-23, Melding: TAK-0401): a PR that adds something a user must learn brings a short guide in `backend/resources/guides/` (what it is, modules, rights, settings, steps). The app shows guides on the test environment only (Handleidingen, the question mark in the top bar). Remove the guide of a released melding in the next PR that touches that folder.
- Small PRs, one topic. A release-notes fragment per change in application code; version numbers and changelog never by hand.
- **Hard rule (Daniël 2026-11-19): code is never merged without a passing Claude code review AND security review.** No admin merge, no bypass of the ruleset, not even when in a hurry or for a small change. A PR without a green review on the current head waits (rerun the review, never circumvent). Only what the workflow itself deliberately skips (docs/tests-only; security review only for security-relevant code) falls outside the rule.
- **Docs-only and conflict resolution without heavy CI** (Daniël 2026-12-12): the required checks still exist and pass, but the heavy jobs skip when there is nothing to test. `.github/scripts/eigen-wijzigingen.sh` decides that per push: only `.md` = skip; on a later push only what is new since the previous tested head counts, provided that the push builds on that head (a force-push checks the whole PR) and that head had no failed or running checks. So: a push with only `.md` skips; if code arrives via a merge of master, everything runs (that merge is tested nowhere). Never with `paths-ignore` at workflow level (required checks then hang). The Claude reviews always stay required; on such a push they only judge the conflict resolution and keep it short.
- **No shared manual lists in docs**: an index or overview that every PR updates causes merge conflicts. Use one file per item and generate the list (`scripts/adr-index.sh`; migration blocks are fixed in `docs/omzetting/migratienummers.md`, used numbers = the `migrations/` folder).
- **Merge queue + review cache** (Daniël 2026-12-13, workflow PR, owner merges): required workflows also trigger on `merge_group` (queue tests PR + master once, no more "branch must be up to date" rebase loops). Claude reviews use `.github/scripts/review-cache.sh`: key = patch-id of the PR's own diff (`base...head`, master changes excluded, no line numbers); a PR whose key already has an akkoord (sticky comment of github-actions[bot]) skips the Claude run. Changed diff = always a fresh full review; in the queue a cached akkoord for exactly that diff is required, never a skip without one. Bump `CACHE_VERSION` in the script when the review prompts change. With the queue, never merge master into a branch only to get up to date; only on real conflicts.
- Auto-merge only when CI and the required reviews are green **and** the review comments on the current head are read and handled (a green review can still have open findings). If a review fails on limits, rerun it.
- Database migrations are positional: at merge take the next free number on `develop`. Several threads often run at once, so the required check `version-must-increase` refuses a new migration number that another pushed branch or `develop` has under another name (`scripts/release/migration-numbers.js`, Melding: TAK-0396). A number is taken from the moment the branch is pushed; the message names the other branch and a free number.
- Tests for edge cases; the same database as production in the tests.
- **Prove a migration, audit or big refactor by running old and new side by side** (Daniël 2026-12-16): same seeded data in a sandbox, automatic read compare, business flows compared on their effects, findings filed without duplicates and never fixed in the same run. Method: `docs/testing/flow-compare.md`; AquaTech runner: `scripts/omzetting/flowrun/`.
- Check UI at 1440 and 375 px via DOM/CSS measurement; no screenshots unless asked.
- One deep security scan before go-live.
- Run `/structuurcheck` at every big milestone (e.g. a release with migrations, a new module or before go-live), and raise structural improvements (type checking, architecture, tests, management) yourself as the project grows.
- No model names or IDs in commits, PRs, code or docs. Never secrets, passwords or personal data in repo, chat or memory (certainly not in a public repo).
- **Enforce bans with hooks, not only as text**: mechanically checkable "do not" rules live in `.claude/hooks/rules.mjs` and are blocked by one Node script (`guard.mjs`, `PreToolUse` in `.claude/settings.json`); only new lines in a change count. A new ban that fits a pattern: one rule in `rules.mjs` + a test in `guard.test.mjs` (`node --test .claude/hooks/`). What needs judgment (merge conditions, parallel threads, business rules) stays text, CI or branch protection. Override only by the human: `AQUATECH_HOOKS_OFF=1`.
- A new external integration: setting in the app, status and log visible, never tokens in the output.
- **Freeze the old codebase at cutover** (Daniël 2026-12-14): in a strangler conversion, once the new stack goes live nothing new is built in the old code anymore, also not by scheduled report runs. Reports and tasks are built only in the new stack. The old code only changes for the cutover or a fallback, with the owner's OK, until it is removed. Enforce it with the guard hook (freeze list), not only as text.

## Beslisladder vóór nieuwe code (against overbuilding)
Walk this ladder before writing new code and stop at the first step that solves it:
1. **Must it exist?** Does the task really ask for it? If not: do not build and say so.
2. **Does it exist in the codebase?** Search first and reuse or extend; no second copy.
3. **Can the standard library do it?** No own helper for what is built in.
4. **Can the platform or browser do it natively?** (database, HTML/CSS, Web APIs) No script for what CSS or the database can do.
5. **Can an already installed dependency do it?** Use what is there.
6. **Only then a minimal new change**, as small and simple as possible. No new dependency without a clear reason, which goes in the PR description.

Simplicity is not code golf: names, comments and readability stay per the code style. No speculative options, abstractions or settings "for later".

## Default preferences (adjust per user)
- Language and time zone: Dutch, Europe/Amsterdam (for client-facing output; internal work in English, see *Language policy*).
- Exports as Excel (.xlsx), no CSV, unless explicitly asked.
- Term "KPI's" instead of "kengetallen" or "cijfers".

## Server tasks and scripts
- Never give the user loose server commands in chat. If a change needs something on the server, add a server task that shows as a checklist in the app (visible only when something is open).
- One fixed command runs everything, as root on the hypervisor host (e.g. Proxmox). Guest machines have root login off, so scripts go via ssh as a normal user + sudo.
- Raw GitHub files always at a fixed commit SHA, never on a branch.
- Home connection at a consumer ISP: outbound port 25 is probably blocked; mail via an API (e.g. Microsoft Graph) or port 587.
- Backups configurable and visible in the app, with an optional external copy.

## Project files and overviews
- Audits, task lists and reports as Excel in the project files, with a status column that threads update.
- A maintained waiting list/overview is updated by the coordinator at every change in the queue.
- Keep project memory compact: durable agreements and ongoing work, no lists of finished PRs.

## External search and research: Firecrawl
- Use the Firecrawl connector by default for external data and research: web search, reading pages, structured data (Alexandria), developer docs, papers and legislation. So not WebSearch, WebFetch or the `web-fetch` agent.
- If the Firecrawl tools are deferred, load them first with ToolSearch (query `firecrawl`). Pass the same instruction to subagents that search externally.
- Fall back to other web tools only when Firecrawl is missing, fails or does not fit (page behind a login, local page). Say so in one line.
- Never put customer names, personal data, internal hostnames or secrets in queries or in `objective`.

## Graphify (code graph for threads, decision Daniël 2026-12-11)
Exception to "no third-party tools": Graphify (`graphifyy`, pinned version in `.claude/hooks/graphify-start.sh`) builds a knowledge graph of the code. It runs only as a session aid (SessionStart hook, ~25 s, no model, no key; the install fetches uv and graphifyy from PyPI, pinned version, no hash check; the hook skips CI (`GITHUB_ACTIONS`)); it is not in the image or the app.
- `graphify def NAME`, `graphify callers NAME`, `graphify importers FILE`, `graphify outline FILE`, `graphify query "question"` give file:line without broad greps. A `graph-miss` or empty answer: fall back to `rg`.
- `graphify-out/` is in `.gitignore` and never committed (9.7 MB per version, rebuilds in ~12 s). After big changes: `graphify update .`.
- Steering: `.claude/hooks/graphify-guard.sh` (PreToolUse Bash|Grep and Read|Glob) gives a hint with graph hits; only a hint, never blocks, next to `guard.mjs`. Docs: `graphify section "<heading>"`. Measurement 2026-12-11: ≈95% less context output (`graphify/meting-2026-12-11.xlsx`).
- **Old app removed** (Daniël 2026-12-18, Melding: TAK-0201): `hub/` is gone from the repository and CI, and servertaak 034 removes its container after a final backup. There is no frozen-code exception any more; everything is built in `backend/` + `frontend/` + `ops/`. Old behaviour as reference: `git show 8ab44b2cb104:hub/<path>`. Release notes: `scripts/release/release-notes.js` writes `VERSION`, `CHANGELOG.md` and `backend/resources/releases/releases.js`. Server tasks: script in `ops/servertaken/` plus a numbered task in `deploy/apps01/pve/servertaken.sh`.
