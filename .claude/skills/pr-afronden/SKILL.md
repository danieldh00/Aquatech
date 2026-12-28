---
name: pr-afronden
description: Finish a branch into a merge-ready PR to develop (local checks, changes fragment, docs, status file, PR text, reviews, and the melding after the merge).
---

# Finish PR

1. Locally green, only what is touched:
   - backend: `cd backend && php artisan test --filter=<domain>`, `vendor/bin/phpstan analyse`, `vendor/bin/pint --test`
   - frontend: `cd frontend && npm test`, `npm run type-check`, `npm run lint`
   - guardrails (if `.claude/hooks/` or `.githooks/` change): `node --test ".claude/hooks/*.test.mjs" ".claude/hooks/__tests__/*.test.mjs"`
   - `backend/` touched: the agent `tenancy-reviewer`; a screen touched: the agent `design`
2. Fragment `changes/<short-name>.md` per `changes/README.md` for every PR that changes the app. Docs or CI only: label
   `geen-releasenotes` instead. Version, tag, release, `VERSION`, `CHANGELOG.md` and `releases.js` are written by
   `release.yml` only (guardrails block them).
3. Docs in the same PR: the one file of the feature in `docs/features/`, a guide in `backend/resources/guides/` if a user
   must learn something (`docs/features/guides.md`), and an ADR for a new decision (`/adr-toevoegen`).
4. Status: one own file per PR, `docs/stand/<date>-<short-name>.md`, English: what was done, choices, what follows, what the
   owner must do. Shared status files cause conflicts between parallel PRs.
5. One PR per builder thread, base `develop`. Later work of the thread goes into the same open PR.
   Workflow files (`.github/workflows/`) go in a separate PR that the owner merges himself.
6. PR text in Dutch: what and why, a line `Melding: TAK-xxxx` per melding, how the rules are met (queries, tenant, rights,
   speed), new dependencies justified, and a measurement if the PR touches loading.
   The repo is public: no names of people or customers, no customer data, screenshots with data, hostnames, secrets or
   model names in PRs, commits and code.
7. Reviews: the Claude code review and the Claude security review are required on every PR. Never merge without both
   verdicts, never set review labels yourself, no admin merge. Work in a draft PR until the work is done. Fix blocking
   findings and answer the rest briefly with a reason; read the comments on the current head before the merge.
8. Merge `develop` into the branch only on a real conflict or when GitHub requires an up-to-date branch. A push that
   leaves the PR's own diff unchanged reuses the review verdicts. On a conflict, solve it without asking:
   - a migration or ADR number: take the next free number
   - anything else: keep the intent of both sides, never drop the other change, and write in the PR what was resolved and how

   Then rerun the touched tests and push.
9. After the merge into `develop`: set each melding to `testing` with `test_instructions` and `test_url`, never to done
   (`docs/release-develop-master.md`). A next task starts fresh from `origin/develop`.
