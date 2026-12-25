---
name: pariteit-check
description: Compare a screen or flow of the removed old app (from git history) with the current version and check that every field and datum came along. Use when something from the old app seems to be missing.
disable-model-invocation: true
---

# Parity check old vs new

The old app (`hub/`) is removed from the repo; its code is only in git history at commit `8ab44b2cb104`. It does not run
any more, so compare by reading the old code against the running new screen.

1. Old side: `git ls-tree -r --name-only 8ab44b2cb104 hub/frontend/<module>/` lists the files,
   `git show 8ab44b2cb104:hub/<path>` shows one. Earlier screenshots, if any: `/mnt/project-files/design-pariteit/<domain>/oud/`.
   New side: routes in `frontend/src/router/index.ts` (app) or `backend/routes/shop.php` (webshop). One row per screen.
2. Open the new screen at 1440 and 375 px with Playwright and test data (as the `design` agent does).
3. Per screen compare:
   - fields: every column, filter, sort, button, dialog and print/PDF/Excel output of the old screen exists in the new one
   - data: every value of the old record shows up, including edge cases (empty, long text, foreign VAT, archived)
   - behavior: direct links (`?id=`), back button, offline where the old screen had it
   - layout: order of blocks, buttons, empty and error states
4. Fix a small gap in the same PR. Something that was dropped on purpose (ADR, `docs/features/`) is not a gap. List the
   rest in the status file `docs/stand/<date>-<name>.md` under "Open parity gaps".
5. Run the `design` agent after fixes and put a table in the PR: screen / fields / data / behavior / layout with OK or the gap.
