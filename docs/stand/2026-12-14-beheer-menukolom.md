# Status: Beheer menu in its own page column

Main sidebar shows one "Beheer" entry again (old app). Beheer screens (`/beheer/*`) render inside `BeheerLayout.vue`: search field "Zoek instelling…" and collapsible groups in the old order (Overzicht, Organisatie & gebruikers, Webshop, Modules, Koppelingen, Toegang & beveiliging, Systeem), one group open at a time; at 375 px the column folds into one button. Groups, names and search words: `frontend/src/beheer-menu.ts` (source: `hub/frontend/beheer/indeling.js`). Module guard of Beheer screens still works (`moduleOfRoute` reads the menu).

Choices: new "Instellingen" sits under Organisatie & gebruikers; "Google Drive" and "Overname oude app" under Systeem. "Plannen" and "Seizoensherinneringen" link to screens outside `/beheer`, so the column is gone there. Tests: `navigation.spec.ts`, `AppHeader.spec.ts`, `e2e/team.spec.ts`.
