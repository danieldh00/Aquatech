---
name: pariteit-check
description: NEW stack. Compare an old-app screen with its new-stack version at 1440 and 375 px and check that every field and datum comes along. Use on every conversion or parity PR, from day one.
disable-model-invocation: true
---

# Parity check old vs new (lesson of the conversion)

Rule (Daniël 2026-12-13): every conversion compares screen by screen, old vs new, at 1440 and 375 px, and checks that all data and fields come along. Never "rebuild in house style".

1. List the screens of the domain: old routes from `hub/frontend/<module>/` (use `graphify outline <file>`), new routes from `frontend/src/router/index.ts`. One row per screen.
2. Per screen, old and new, at 1440 and 375 px with Playwright (`$(npm root -g)/playwright`, test data like the `design` agent). Same data on both sides. Images go to `/mnt/project-files/design-pariteit/<domain>/oud|nieuw/` (`<screen>-1440.png`, `<screen>-375.png`). Look at them yourself; do not put screenshots in the PR.
3. Per screen compare:
   - layout: order of blocks, columns, spacing, colors via `--at-*`/`huisstijl.css` variables, buttons, empty and error states;
   - fields: every column, filter, sort, button, dialog and print/PDF/Excel output of the old screen exists in the new one;
   - data: every value of the old record shows up (spot check 3 records, including an edge case: empty, long text, foreign VAT, archived);
   - behavior: links direct (`?id=`), back button, offline where the old screen had it.
4. Gaps: fix small ones in the same PR; list the rest in the status file `docs/stand/<date>-<name>.md` under "Open parity gaps" and in the memory note of the domain (`/design-pariteit-<domain>.md`). Shared `Ui*` components change only via the thread "Nieuwe app 1-op-1 gelijk aan oude ontwerp".
5. Run the `design` agent after fixes (overflow, overlap, axe).
6. Result in the PR text: table screen / 1440 / 375 / fields / data with OK or the gap.
