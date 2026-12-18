# ADR 0151: Mobiele app (PWA) at /pwa

**Status:** accepted · **Date:** 2026-12-16 · **Extends:** ADR 0014 (speed rules, main bundle budget), ADR 0077 (planner as its own page), ADR 0143 (module switches) · Melding: TAK-0036

ADR block 0151-0154 is reserved for the mobile app thread.

## Context
The owner wants the backoffice as an app on an Android phone, with quick screens for purchase orders (status and dates
from supplier chats on WhatsApp), receiving and articles. Requirements: a separate address `/pwa`, an on/off module,
roles linkable to parts of the app, reuse of existing endpoints, and a menu exactly equal to the pc menu (same names,
same order). Offline work, push notifications and an app-store app are out of scope for now. The main bundle of the SPA
is at its 50 KB budget.

## Decision
- **Own page of the frontend build**, like the planner: entry `frontend/pwa/index.html` + `src/pwa/main.ts`, own router
  with history base `/pwa/`, every screen lazy. nginx serves `/pwa/` (and every address below it) with the SPA headers;
  `manifest.webmanifest`, icons and `sw.js` come from `public/pwa/`.
- **Installable, online only**: the manifest has `scope: "/"`, so the app's own screens under `/app/` (opened from the
  ☰ menu) stay inside the installed app window. The service worker (scope `/pwa/`) caches nothing and only shows a Dutch
  "Geen verbinding" page for a navigation without network. The SPA's own `/app/sw.js` (retiring the old app's worker)
  is untouched.
- **☰ menu = the pc menu**: `PwaMenu.vue` renders `navigation.ts` with the same classes as `AppHeader.vue`, as plain links
  to `/app/<screen>`. The addresses come from a list (`src/pwa/menu-links.ts`) checked by a test against the router:
  importing the app's routes into the PWA entry reshaped the shared chunks and pushed the main bundle over its budget.
- **Switch and rights**: module `pwa` (Mobiele app, category Dashboard en app, default on) and right `pwa` (Mobiele app);
  migration 0623 gives it to the fixed role beheerder. Parts of the app get their own right (`pwa.<part>`, needing `pwa`
  and the right of the endpoints they use) in the slice that builds them, so a role can be linked per part in
  Beheer > Rollen. Endpoints that exist only for the app carry `module:pwa` and the part's right; endpoints in a domain that
  only the app uses so far (the purchase order timeline of part 2) keep the domain's checks and add the part's right.
- **Sign-in**: without a session the app opens `/app/inloggen?terug=/pwa/…`; the login screen returns to `/pwa/…` with a
  full page load.

## Consequences
- A new menu entry needs a line in `MENU_PATHS` (the test names it).
- The PWA shares chunks with the SPA (Vue, session, navigation); a change there can still move the main bundle size,
  which `bundle-budget.mjs` keeps guarding.
