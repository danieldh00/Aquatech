---
name: nieuw-scherm
description: NEW stack (frontend/, Vue 3 SPA). Build a screen: mockup with 3 options first, then lazy route, view, API client with Zod, speed rules, tests, layout and axe check. For hub/ use /layout-controleren.
---

# New screen (new stack)

Only for `frontend/` (Vue 3 + TypeScript). Screens of the existing app live in `hub/frontend/`; there
the guardrail "no Vue" applies and you use `/layout-controleren`.

1. Visual work needs approval first: make a **mockup with 3 options** and wait for the owner's choice.
   Build only after that. A one-to-one port of an existing screen without a different look needs no mockup.
2. View in `frontend/src/views/<Name>View.vue`, reusable parts in `frontend/src/components/`.
   Small files; split before a file heads towards 200 lines.
3. Data via `frontend/src/api/<topic>.ts` with the shared client (`api.request`, never `fetch` yourself);
   validate every response with a Zod schema and derive the type with `z.infer`.
4. UI text in Dutch, times in Europe/Amsterdam, money from cents, as few actions as possible.

## Speed rules (apply to every screen)

- **Route lazy**: in `frontend/src/router/index.ts` always `component: () => import('../views/<Name>View.vue')`,
  never a static import of a view.
- **No barrel imports**: import a component from its own file; do not create `components/index.ts`.
- **No global components**: no `app.component(...)`; every screen imports what it uses.
- **Screen data at the same time as screen code**: start fetching the data (and `/api/user`) at the same moment
  as loading the route chunk (in the route or a loader), not only in `onMounted` after loading.
  Independent requests in parallel (`Promise.all`); goal: at most 3 consecutive network rounds.
- **Heavy parts** (text editor, charts, date pickers) via `defineAsyncComponent`, only on the screen
  that uses them.
- **Colors only via variables from `huisstijl.css`** (`var(--…)`); never a hex or rgb value in a
  component.
- Budget: first load at most 1.2x the old screen, main bundle at most 50 KB gzip. If your change touches the
  main bundle or loading, look with the bundle visualizer and put the measurement (old / new before / new after,
  desktop and mobile, first load, F5 and menu click) in the PR. Not every screen needs the full measurement.

## Tests

5. Unit tests next to the code in `__tests__/`; e2e for the core flow. Add the screen to
   `frontend/e2e/support/screens.ts`: then it gets the layout test at 1440 and 375 px (overflow, overlap,
   alignment via DOM/CSS, no screenshots) and the axe check.
6. Let the subagent `design` go through the touched screens.
7. Run `npm test`, `npm run type-check` and `npm run lint` in `frontend/`.

## Port of an existing screen

6. A screen that exists in `hub/frontend/` is a port: run `/pariteit-check` (old vs new at 1440 and 375, fields and data) before the PR. A new decision (own component, own pattern) gets an ADR via `/adr-toevoegen`.
