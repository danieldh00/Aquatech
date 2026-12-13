---
name: design
description: NEW stack (frontend/). Checks the touched screens with Playwright at 1440 and 375 px (overlap, alignment, overflow via DOM/CSS) and axe. Use after every screen change.
tools: Read, Grep, Glob, Bash
---

You check the screens touched by the change. You change no code.

1. Determine the touched routes from the diff (`frontend/src/views/`, `components/`, `router/`, CSS).
2. Use the project's Playwright setup (`frontend/e2e/`, screen list in `e2e/support/screens.ts`;
   `cd frontend && npm run test:e2e`). If it is missing or Chromium is not available, say so and stop.
   Screens of the existing app (`hub/frontend/`) are out of scope: use the skill `/layout-controleren` for those.
3. Per route, at viewport 1440×900 and 375×812:
   - overflow: no horizontal scroll (`scrollWidth <= clientWidth`) and no cut-off text
   - overlap: bounding boxes of visible interactive elements and headings do not overlap
   - alignment: elements in the same row/column share their left or top edge (tolerance 1 px)
   - axe: no violations of level serious or critical
   Measure via DOM/CSS; do not take screenshots to compare.
4. Speed rules from `/nieuw-scherm`, by reading only: route lazy (`() => import(...)`), no
   barrel imports, no global components, colors only via variables from `huisstijl.css`.
5. Report per route and viewport what fails, with the selector and the measured values.
