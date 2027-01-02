# AquaTech Hub — working memory

Stack: `backend/` (Laravel JSON API, Inertia SSR for the webshop and the website aquatechservice.nl), `frontend/` (Vue 3 SPA under `/app/`, and the Vue pages of shop and website), `ops/` (Docker images, compose, servertaken).

Read next, only what the task needs:
- `AGENTS.md`: codebase map, commands, guardrails, server tasks, deploy.
- `backend/CLAUDE.md`, `frontend/CLAUDE.md`, `ops/CLAUDE.md`: rules per part.
- `docs/features/`: one short file per existing feature. Check it before building; add or update the file in the same PR.
- `docs/WERKWIJZE.md`: threads, user reports, branches, testing, release, reviews. `docs/AQUATECH-CONTEXT.md`: product, business rules, environments.
- `docs/adr/`: decisions (a new decision gets an ADR, skill `/adr-toevoegen`). `docs/stand/`: status per PR. `docs/ARCHITECTUUR-NIEUW.md`: architecture. Runbooks: `docs/` and `ops/README.md`.

When these files disagree, this file wins.

The old Node app (`hub/`) is removed (Melding: TAK-0201). To see how something used to work: `git show 8ab44b2cb104:hub/<path>`. Never rebuild anything in a `hub/` folder.

## What is live
A release to `master` reaches real visitors: the VPS runs the production Hub with aquatechservice.nl. The new webshop is not live yet and stays noindex. `develop` only reaches the test environment apps01. Table: `docs/AQUATECH-CONTEXT.md`, *Environments*.

## Language policy (Daniël 2026-12-13)
- Work internally in English: plans, briefs, subagent prompts, memory, code comments, commit messages, runbooks and other internal files.
- Reply to Daniël in Dutch, tersely (Daniël 2026-12-16).
- What users, clients or colleagues read is Dutch: app UI text, comments on a TAK-melding or dashboard task, emails and Teams messages, PR descriptions, output of scripts they run.
- Keep proper nouns, product names, paths, UI labels, menu paths (e.g. "Beheer > Koppelingen"), terms like ARTIKELGROEP/SUBARTIKELEN and quoted error messages exactly as they are.
- When you edit an internal Dutch file for a task, translate the whole file, unless another thread is working in it. Dutch code comments stay until their file is touched.

## Release notes and version
- A PR never edits `VERSION`, `CHANGELOG.md` or `backend/resources/releases/releases.js`: after the merge to `master`, `release.yml` writes them from the fragments and commits with `[skip ci]`.
- Every PR that changes the app adds one fragment `changes/<name>.md` (format: `changes/README.md`). A PR with only docs or CI gets the label `geen-releasenotes`. The check `version-must-increase` guards both.

## Meldingen (user reports, TAK-xxxx)
How to handle one: `docs/WERKWIJZE.md`, *User reports*. What matters while building:
- Solve the problem behind the wish within the existing structure; a report never triggers a rebuild or refactor.
- A bug gets a test that shows it first, then the fix. A new screen or other look gets mockup options on the report first.
- The repo is public: PRs, commits and code name only `Melding: TAK-xxxx`, never people, customer data or screenshots.

## Beslisladder vóór nieuwe code (decision ladder, Daniël 2026-11-27)
Stop at the first step that solves it:
1. **Must it exist?** If the task does not really ask for it, do not build it and say so.
2. **Does it exist in the codebase already?** Search first, then reuse or extend; no second copy.
3. **Can the standard library do it?**
4. **Can the platform or browser do it?** (database, HTML/CSS, Web APIs)
5. **Can an installed dependency do it?**
6. **Only then a minimal new change.** A new dependency needs a clear reason in the PR description.

Simple is not code golf: names, comments and readability follow the code style. No options, abstractions or settings "for later".

## Server work
Daniël never gets a loose server command. Server work is a script in `ops/servertaken/` (skill `/servertaak`) plus a numbered task (skill `/servertaak-toevoegen`). Claude starts that task itself through the connector `servertaken`, never in another way; what needs his yes first is in `AGENTS.md`, *Server tasks*. Fetch raw GitHub files at a fixed commit SHA.
In the cloud sandbox, stop a process by its PID, never with `pkill -f`.

## Graphify (code graph, Daniël 2026-12-11)
The SessionStart hook builds a graph of the code in `graphify-out/` (not committed). It is the one exception to "no third-party tools" and runs only as a session aid.
- `graphify def NAME`, `graphify callers NAME`, `graphify importers FILE`, `graphify outline FILE` and `graphify query "question"` give file:line at a fraction of the output of a broad grep. On a `graph-miss` or an empty answer, use `rg`.
- `graphify section "<heading>"` prints one section of a `.md` file (real `#` headings only).
- After big changes: `graphify update .`. Paid extraction (`graphify extract`) only after Daniël's OK. Do not run `graphify claude install`: it writes its own section into this file.
- `.claude/hooks/graphify-guard.sh` adds hints with graph hits to a search. They never block.

## External search and research: Firecrawl
- For external data (web search, reading pages, structured data, developer docs, papers, legislation) use the Firecrawl connector, not WebSearch, WebFetch or the `web-fetch` agent. If its tools are deferred, load them with ToolSearch (query `firecrawl`). Tell subagents that search externally the same.
- Use another web tool only when Firecrawl is missing, fails or does not fit (page behind a login, local page), and say so in one line.
- Never put customer names, personal data, internal hostnames or secrets in a query or in `objective`.
