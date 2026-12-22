# Reusable: UI-componenten
Shared Vue building blocks (buttons, cards, fields, tables, dialogs, pager, pills) and the submit helper that every screen should use. On the phone the page never gets wider than the screen and cannot zoom out (viewport `minimum-scale=1.0`, `overflow-x: clip` on html/body and a width fix for iOS date fields in frontend/public/app-shell.css, Melding: TAK-0133); pinch zoom-in stays.
Where: frontend/src/components/ui/, frontend/src/composables/useSubmit.ts, frontend/src/api/http.ts
ADR: 0014
`UiRowMenu` is the ⋯ action menu of a table row: its panel is placed fixed under the button (CSSOM, no style attribute), so the scrolling `UiTable` wrapper never clips it; it closes on a choice, an outside click, Escape, scroll and resize (Melding: TAK-0339). `UiTable` takes `rowAttrs(row, index)` for extra row attributes and listeners, such as drag-and-drop.
