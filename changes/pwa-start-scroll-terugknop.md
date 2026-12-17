---
titel: Mobiele app scrolt niet meer onnodig en heeft een nettere terugknop
---

## Nieuws
- [pwa] Het startscherm van de mobiele app scrolt niet meer als alles al op het scherm past.
- [pwa] Op schermen zonder knoppen is de terugbalk nu alleen een kleine ronde terugknop in plaats van een brede witte balk.

## Changelog
Melding: TAK-0150. `PwaApp.vue`: `.app-main` is een flex-kolom met `min-height: 100dvh`, `.pwa-content` en `.pwa-start` vullen met `flex: 1 0 auto` in plaats van een calc() die de safe-area één keer te weinig aftrok. `PwaActionBar.vue`: zonder acties alleen een ronde terugknop (`pwa-actionbar--bare`). Tests: `e2e/pwa-shell.spec.ts`, `src/pwa/__tests__/pwa-shell-css.spec.ts`.
