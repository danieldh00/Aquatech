---
name: pr-afronden
description: NEW stack (backend/, frontend/, ops/). Finish a branch into a merge-ready PR: local checks, changes fragment, status file in docs/stand/, ADR, reviews. For a PR that touches only hub/ use /pr-voorbereiden.
---

# Finish PR (new stack)

For PRs of the migration (`backend/`, `frontend/`, `ops/`). If the PR touches only `hub/`, use
`/pr-voorbereiden`. If it touches both, both lists apply.

1. Locally green, only what is touched:
   - backend: `cd backend && php artisan test --filter=<domain>`, `vendor/bin/phpstan analyse`, `vendor/bin/pint --test`
   - frontend: `cd frontend && npm test`, `npm run type-check`, `npm run lint`
   - guardrails (if `.claude/hooks/` or `.githooks/` change): `node --test ".claude/hooks/*.test.mjs" ".claude/hooks/__tests__/*.test.mjs"`
   Locally an older PHP than the project asks for may run; CI is leading.
2. Fragment: `changes/<short-name>.md` per `changes/README.md`. Never touch a version, tag, release,
   `CHANGELOG.md` or `releases.js` yourself (guardrails block that). Missing on a branch that changes
   `hub/`, `backend/`, `frontend/` or `ops/`? Add it yourself; never ask. Docs/CI only: label `geen-releasenotes` instead.
3. Status: **one own status file per PR** in `docs/stand/` (`docs/stand/<date>-<short-name>.md`: what was
   done, what is frozen or migrated, what follows). Do not edit a shared status file: that causes conflicts
   between parallel PRs.
4. Docs: `docs/features/` updated (add or update the one file of the feature in this PR). A new decision gets an ADR in `docs/adr/` (skill `/adr-toevoegen`; it re-checks the number at merge time). If a domain is in migration from this PR on, it goes
   in `docs/omzetting/bevroren.json` (the guardrail `frozen-domain` then blocks changes in `hub/`).
5. Size: PRs of the migration **may be big** (a whole domain with backend, frontend and tests in one
   PR); split only where that really helps the review. One domain per PR.
6. PR text in Dutch: what and why, how the checklist is met (queries, tenant, rights,
   speed), new dependencies justified. For a screen the measurement table (old / new before / new after, desktop
   and mobile, first load, F5 and menu click) if the PR touches loading.
   **Public repo: in PRs, commits and code no names of people or customers, no customer data, no
   screenshots with data, no hostnames or secrets, no model names.**
7. Reviews: the **Claude code review and the Claude security review are required** on every PR; never merge
   without a verdict. Work in a draft PR until the work is done. Fix blocking findings, answer the
   rest briefly with a reason. Never set review labels yourself; no admin merge.
8. Workflow files (`.github/workflows/`): a PR that changes them is **merged by the owner himself**. Preferably put such a
   change in a separate PR and report it, so the rest does not have to wait.
9. Merge queue: never merge `master` into the branch only to get "up to date" (the queue tests PR + master). Only on a real conflict; a rebase that leaves the PR's own diff unchanged reuses the cached Claude verdicts. On a real conflict, silently (no warning, no question to anyone): numbering only (next free migration or ADR number) fix it yourself and push. Any other conflict (migration content, frozen domain, security-relevant code): keep both sides' intent, never drop the other change, and write what was resolved and how in the PR description. Rerun the touched tests, then push. Daniël is never asked or notified for this.
10. After the merge into `develop`: set each melding to `testing` with `test_instructions` and `test_url`, never to done
    (`docs/release-develop-master.md`). Delete the branch, stop. A next task starts fresh from `origin/develop`.
