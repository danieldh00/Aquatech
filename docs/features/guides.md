# Handleidingen
A short guide per new feature, in the app itself: what it is, which modules, rights and settings it needs (and whether you have them), and the steps to try it. Only on the test environment.
Where: backend/resources/guides/ (one PHP file per guide), backend/app/Domains/Guides/ (`GET /api/guides`), frontend/src/views/HandleidingenView.vue (`/app/handleidingen`), the round question mark in the top bar (frontend/src/components/AppHeader.vue)
Melding: TAK-0401

- Shown only with `TESTDATA=aan` (ADR 0167). Elsewhere the API answers 404, `guides` in `/api/me` is empty and the button is not there.
- The number on the button is the count of guides for the open screen; a click then shows only those.
- A new guide: `resources/guides/TAK-xxxx-<name>.php` returns a `Guide`. `modules` are keys of `ModuleRegistry`, `rights` keys of `Rights` (all of them needed), `screens` the paths in the app, the first one is opened from the guide. `GuidesTest` checks every file.
- A PR with a new feature brings its guide. Remove the guide of a released melding in the next PR that touches this folder.
