---
name: layout-controleren
description: Check the alignment of a screen at 1440 and 375 px with the Playwright layout check, without screenshots.
---

# Check layout

Rule from Daniël: check alignment at 1440 and 375 px, **no screenshots** in a PR or project files; measure with DOM/CSS.

1. Use the shared classes from `hub/frontend/shared/layout.css` (`.form-grid` with `.full`/`.span-2`/`.cols-4`, `.card-grid` + `.card`, `.form-actions`, `.row.actions`), no own margins per screen.
2. Make sure PostgreSQL runs (`pg_ctlcluster 16 main start`, set the password of `postgres`) and set `TEST_DATABASE_URL=postgres://postgres:<password>@localhost:5432/postgres?sslmode=disable`.
3. Once: `cd hub/backend && npm ci` and `cd tests/layout && npm ci` (Chromium is ready in `/opt/pw-browsers`; no `playwright install`; use `executablePath: '/opt/pw-browsers/chromium'` if the version does not fit).
4. Run `cd tests/layout && node layout-check.js [--rol=<role>]`: every page per role at 1440 and 375 px through the detectors (horizontal overflow, elements outside their container, overlap, table cells outside their row, truncated text, cards of unequal height; shop screens also axe). New findings give exit code 1; details in `layout-rapport.json`.
5. Fix findings in the CSS/HTML. Only with a reason may a finding go into `tests/layout/baseline.json` (`--update-baseline`); that list only gets shorter.
6. A new page or tab: add it to `pagesPerRole` in `layout-check.js` (or the lists `ARTICLE_TABS`/Beheer sections), otherwise it is not checked.
7. Customer journeys (guest order, quote to invoice): `npm run e2e` in `tests/layout`. CI (`layout.yml`) runs both automatically on changes in `hub/frontend/`, `hub/backend/src/webshop/` or `tests/layout/`.
