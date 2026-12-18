---
name: pr-voorbereiden
description: Finish a code change as a PR: tests, changes fragment, README, push, auto-merge, attribution.
---

# Prepare PR

1. Branch fresh from `origin/master` (`claude/<name>`), never on `master`.
2. Run only the touched tests (`node --test test/<name>.test.js`), then `npm run typecheck` and `npm run codestyle`. For a broader run: PostgreSQL via `TEST_DATABASE_URL`.
3. If `hub/` changes: add `changes/<short-name>.md` (format: `changes/README.md`). Never `version`, `CHANGELOG.md` or `frontend/nieuws/releases.js`. Docs/CI with no effect only: label `geen-releasenotes`.
4. `docs/features/` updated (one file per feature, same PR). Features, modules, settings or setup: update `README.md`. If the working method changes: also `docs/WERKWIJZE.md` and AGENTS.md.
5. UI touched: alignment at 1440 and 375 px via DOM/CSS, no screenshots.
6. Push, open the PR with the attribution lines at the top of the description, assign Daniël as assignee and reviewer.
7. Turn on auto-merge (`gh api -X PUT repos/danieldh00/aquatech/pulls/<n>/ccr/auto_merge -f merge_method=squash`). Merge only after truly green CI plus Claude code review and security review; never a bypass. Workflow file changed: Daniël merges himself.
8. After the merge the thread stops.
