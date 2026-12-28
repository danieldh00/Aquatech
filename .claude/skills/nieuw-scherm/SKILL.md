---
name: nieuw-scherm
description: Build or change a screen in frontend/ (Vue 3). Covers mockup choice, lazy route, view, API client with Zod, speed rules, tests, layout and axe check.
---

# New screen

1. A new screen or another look needs approval first: make a mockup with 3 options and wait for the owner's choice.
   Skip this when he already described the look, or when an existing screen only gets a field or button in the same style.
2. View in `frontend/src/views/<Name>View.vue`, reusable parts in `frontend/src/components/`. Look for an existing `Ui*`
   component first. Split a file before it heads towards 200 lines.
3. Data via `frontend/src/api/<topic>.ts` with the shared client (`api.request`, not `fetch`). Validate every response
   with a Zod schema and derive the type with `z.infer`.
4. UI text in Dutch, times in Europe/Amsterdam, money from cents, as few actions as possible for the user.

## Speed rules

- Route lazy: in `frontend/src/router/index.ts` always `component: () => import('../views/<Name>View.vue')`.
- Import a component from its own file. No `components/index.ts` (barrel) and no `app.component(...)` (global).
- Start fetching the screen data together with the route chunk (in the route or a loader), not only in `onMounted`.
  Independent requests in parallel (`Promise.all`); at most 3 consecutive network rounds.
- Heavy parts (text editor, charts, date pickers) via `defineAsyncComponent`, only on the screen that uses them.
- Colors only via variables from `huisstijl.css` (`var(--…)`), so the house style stays in one place.
- The main bundle has a budget (`frontend/scripts/bundle-budget.mjs`); make the bundle smaller, do not raise the budget.
  If the change touches the main bundle or loading, put a measurement (`develop` / this branch, desktop and mobile, first
  load, F5 and menu click) in the PR. Other screens do not need it.

## Check

5. Unit tests next to the code in `__tests__/`; e2e for a core flow. Add the screen to `frontend/e2e/support/screens.ts`:
   it then gets the layout test at 1440 and 375 px and the axe check.
6. Let the subagent `design` go through the touched screens.
7. In `frontend/`: `npm test`, `npm run type-check`, `npm run lint`.
8. A new pattern or shared component that others will ask about gets an ADR (`/adr-toevoegen`).
