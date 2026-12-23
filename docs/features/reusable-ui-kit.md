# Reusable: UI-componenten
Shared Vue building blocks (buttons, cards, fields, tables, dialogs, pager, pills) and the submit helper that every screen should use. On the phone the page never gets wider than the screen and cannot zoom out (viewport `minimum-scale=1.0`, `overflow-x: clip` on html/body and a width fix for iOS date fields in frontend/public/app-shell.css, Melding: TAK-0133); pinch zoom-in stays.
Where: frontend/src/components/ui/, frontend/src/composables/useSubmit.ts, frontend/src/api/http.ts
ADR: 0014
`UiRowMenu` is the ⋯ action menu of a table row: its panel is placed fixed under the button (CSSOM, no style attribute), so the scrolling `UiTable` wrapper never clips it; it closes on a choice, an outside click, Escape, scroll and resize (Melding: TAK-0339). `UiTable` takes `rowAttrs(row, index)` for extra row attributes and listeners, such as drag-and-drop.
Room between blocks (Melding: TAK-0430) is solved once. `UiCard` and `.stack` space their content with a gap; the content of a `UiDialog`, a `<form>` without a class and a `.flow` box get 12 px between blocks (`src/assets/main.css`); buttons in one `UiTable` cell get 8 px; gaps in CSS use `--space-1` to `--space-4` from `public/huisstijl.css`. New screens use these instead of an own margin.
Guards: `e2e/screens.spec.ts` fails when fields, notices, cards, tables or buttons are less than 4 px apart (a button below a field: 8 px) on any screen or in any of its dialogs at 1440 and 375 px (`findCrowding` in `e2e/support/layout.ts`; a deliberately joined group gets `data-layout-joined`). `e2e/crowding.spec.ts` does the same for states behind a click. `src/__tests__/css-variables.spec.ts` fails on a CSS variable that nobody defines.
One style (Melding: TAK-0442), the same on every screen; `e2e/one-style.spec.ts` checks a set of screens:
- Dates "12 dec 2026" (`dateStyle: 'medium'`, or `shortDay` from `src/utils/day.ts` for a yyyy-mm-dd text; `LocalDay::label` in the backend), amounts "€ 12,10".
- Main button green (`variant="primary"`), delete red (`variant="danger"`), export white with the text "Exporteer naar Excel".
- Page title 26 px navy (22 px in the mobile app), card title 15 px dark grey.
- Tabs of a page: `UiTabs`. A switch between views or filters: `ChoiceSwitch`. A yes/no question: `askConfirm` from `ui/ask-confirm.ts`, never `window.confirm`.
