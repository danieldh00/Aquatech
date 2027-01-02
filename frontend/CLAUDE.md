# frontend/CLAUDE.md

Frontend of AquaTech Hub (ADR 0010): Vue 3 + TypeScript strict + Vite as SPA.
The app runs under `/app/` (build with base `/app/`, ADR 0012) and sits only behind the login. The webshop pages are in
`src/shop/`: Vue rendered on the server through Inertia SSR (`vite.shop.config.ts`). `src/website/`: the same for aquatechservice.nl, with hydration (`vite.website.config.ts`, `docs/features/website.md`).
Talks to the API on the same origin (`/api`, `/sanctum`). In development Vite proxies those paths to
`php artisan serve` on port 8000.

## Structure

- `src/api/<topic>.ts`: API client per domain. Every response has a Zod schema; types come from
  `z.infer`, never typed separately next to it. Example: `src/api/status.ts`.
- `src/api/http.ts`: shared client (`api.request(path, { method, body, schema })`). Handles Sanctum CSRF
  (`XSRF-TOKEN` → `X-XSRF-TOKEN`, one retry on 419) and same-origin cookies. Never call `fetch` yourself.
  A 401 (see below) or a 403 `two_factor_required` is reported by the client to the handler from
  `src/router/index.ts` (clear the session and go to `/inloggen`, or to `/beveiliging`); the error then continues as normal.
  A 401 is expected (no session expiry) at `/api/me`, login, the 2FA challenge and logout.
- `src/api/errors.ts`: `ApiError` (with Dutch `userMessage`), `ApiValidationError` (422, `fieldErrors`)
  and `ApiContractError` (response deviates from the schema).
- `src/session.ts`: logged-in user (`session.user`), `refreshSession()`, `signOut()`. `src/utils/safe-redirect.ts`: `safeRedirect()`.
- `src/router/guard.ts`: routes are private by default; public with `meta: { public: true }`. Without 2FA
  a user can only go to `/beveiliging` (ADR 0013).
- `src/composables/useSubmit.ts`: form submission with `busy`, `error` and `fieldError(field)` from 422.
- `public/huisstijl.css`: colors, font and sizes as CSS variables, at a fixed address so the webshop
  can load it too (ADR 0015). `public/app-shell.css`: styling of the shell in `index.html`.
- `src/views/`: screens (one per route). `src/components/`: reusable parts.
- Tests next to the code in `__tests__/`. `src/__tests__/fake-api.ts`: `fakeApi(routes)` for an own
  client, `stubFetch(routes)` for components that use the shared `api`.

## Rules

- No `any`; ESLint `strictTypeChecked` and `vue-tsc` must be clean.
- A new screen or other look: a mockup with 3 options first, then build (ADR 0018).
- UI text in Dutch. Show times in Europe/Amsterdam.
- Colors and sizes come from `public/huisstijl.css`. A component uses only the variables, never a
  literal color (no `#172f5e`, `rgb(...)` or color name in a component or in `src/assets/`).
- No money calculation in the frontend: amounts and totals come from the API (ADR 0016). The planner core does live here.
- `src/main.ts`, `src/router/index.ts` and `vite.config.ts` are changed by one thread at a time: check that no other
  open branch touches them.

## Speed

Fixed build rules from the first PR (ADR 0014):

1. **Load in parallel.** `modulepreload` for the main bundle and the route chunk, preload fonts, and fetch the
   session (`/api/me`) and the screen data at the same time as the screen code. At most 3 consecutive network rounds.
2. **Small main bundle**, at most 46 KB gzip (`scripts/bundle-budget.mjs`, nearly used up; the screen table is a lazy chunk, ADR 0014). No barrel imports (`components/index.ts`), no global
   registration of components, every route lazy (`() => import()`). Heavy parts (editor, charts,
   date picker) via `defineAsyncComponent`, only on the screen that uses them.
   Header and sidebar (`AppHeader.vue` + `navigation.ts`) are their own chunk (`LazyAppHeader.ts`): a menu line costs
   nothing in the main bundle. Zod does not belong in the main bundle: `/api/me` validates with a `LazySchema` (`api/me.ts`,
   schema in `api/me-schema.ts`, loads together with the request), `errors.ts` checks the 422 body by hand.
3. **Cache.** Bundle and assets with a hash in the name and immutable headers, safe on a new version.
4. **Shell.** Header bar and empty sidebar (wide screen) are directly in `index.html` (`public/app-shell.css`), so
   they are visible at first paint; until the header chunk arrives, `LazyAppHeader.ts` draws the same classes.
5. **Only behind the login.** Public pages stay server-rendered.

Measure before against after (`develop` against the branch; Playwright, 5 runs, median, desktop and mobile 4G with 150 ms
RTT and CPU 4x; goal: first load at most 1.2 times before) only at a milestone or for a screen with new heavy parts. No
measurement per PR.

## Tests

| Kind | Where | Command |
|---|---|---|
| Unit (Vitest) | `src/**/__tests__/` | `npm test` |
| E2e, layout, axe (Playwright) | `e2e/` | `npm run test:e2e` |

- A test that saves something also checks what was sent, not only that a request was made (Melding: TAK-0547):
  `stubFetch(...)` returns the calls, and `calls.sent('PUT /api/...')` gives the body of the last one (JSON or form).
  Fill in a value that differs from the default, so a mix-up of cents, minutes or yes/no turns the test red.
- Playwright runs against the production build (`vite preview`) at 1440 and 375 px. The API is mocked per test
  (`e2e/support/api-mock.ts`, visitor `owner`, `guest` or `owner-without-2fa`); no
  backend is needed.
- New route? Add the screen to `e2e/support/screens.ts` (with `visitor` if it is not the
  logged-in user). Then it automatically gets a
  layout test (overflow, overlap, truncated text, click targets ≥ 24 px; DOM/CSS, no screenshots) and an
  axe check (WCAG 2.2 AA).
- The shop pages are drawn by the real SSR server from the recorded view models: `e2e/support/shop-pages.ts`.
- In CI these tests run in `e2e.yml`.
- Deliberately overlapping elements (overlays) get `data-layout-ignore`.
- A container that deliberately scrolls sideways gets `data-layout-scroll-x`; without that attribute
  the check reports horizontal scrolling, also inside a vertical scroll zone.
- Locally with a preinstalled Chromium: `PW_CHROMIUM_PATH=/path/to/chrome npm run test:e2e`.

## Base components and shell
- A list keeps its search, filters, sort and page in the address with `useListAddress` (`docs/features/list-address.md`), never with watchers of its own.
- Build screens with the parts in `src/components/ui/` (`UiButton`, `UiField`, `UiInput`, `UiSelect`, `UiFormGrid`, `UiCard`, `UiPageHeader`, `UiAlert`, `UiPill`, `UiTable`, `UiPager`, `UiDialog`, `UiEmpty`). Change style there or in `public/huisstijl.css`, never per screen.
- An explanation of a field, checkbox or card goes behind the "?" (`hint` of `UiField`, `UiHelp`, `help` of `UiCard`), never as static text; a current value or warning is `status` of `UiField`. See `docs/features/reusable-ui-kit.md`.
- Import every part directly from its file: no barrel file and no global registration (ADR 0014).
- No `style` attribute or `:style`: the CSP allows only stylesheets. Use a class or a fixed choice as prop.
- Rights (ADR 0168): `can('voorraad.bewerken')` hides or shows; `a|b` = one of them, `a+b` = both. Wrap the editable part of a
  screen in `UiEditArea right="..."` (read-only without the right), give a write button `v-if="can(...)"` and a table column with
  sensitive data `right: 'gegevens.*'`. In API schemas a field the server may leave out uses `src/api/sensitive.ts`.
- The shell (`AppHeader.vue`): navy header bar and sidebar; below 900 px the sidebar is a drawer behind the button *Menu*. A new screen gets a line in `src/navigation.ts`: with `right` (right), `module` (Beheer > Modules), `section` (collapsible subheading within the group, lines with the same subheading consecutive) and `count` (badge from `/api/me`).
- E2E at 375 px: open the drawer first with `openMenu(page)` from `e2e/support/menu.ts`.
