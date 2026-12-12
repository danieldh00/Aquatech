---
name: nieuw-scherm
description: NIEUWE stack (frontend/, Vue 3 SPA). Bouw een scherm: eerst mockup met 3 opties, dan lazy route, view, API-client met Zod, snelheidsregels, tests, layout- en axe-check. Voor hub/ gebruik je /layout-controleren.
---

# Nieuw scherm (nieuwe stack)

Alleen voor `frontend/` (Vue 3 + TypeScript). Schermen van de bestaande app staan in `hub/frontend/`; daar
geldt de vangrail "geen Vue" en gebruik je `/layout-controleren`.

1. Visueel werk vraagt eerst akkoord: maak een **mockup met 3 opties** en wacht op de keuze van de eigenaar.
   Bouw pas daarna. Een één-op-één omzetting van een bestaand scherm zonder ander uiterlijk heeft geen mockup nodig.
2. View in `frontend/src/views/<Naam>View.vue`, herbruikbare delen in `frontend/src/components/`.
   Kleine bestanden; splits vóór een bestand richting 200 regels gaat.
3. Data via `frontend/src/api/<onderwerp>.ts` met de gedeelde client (`api.request`, nooit zelf `fetch`);
   valideer elk antwoord met een Zod-schema en leid het type af met `z.infer`.
4. Teksten in het Nederlands, tijden in Europe/Amsterdam, geld uit centen, zo min mogelijk handelingen.

## Snelheidsregels (gelden voor elk scherm)

- **Route lazy**: in `frontend/src/router/index.ts` altijd `component: () => import('../views/<Naam>View.vue')`,
  nooit een statische import van een view.
- **Geen barrel-imports**: importeer een component uit zijn eigen bestand; maak geen `components/index.ts`.
- **Geen globale componenten**: geen `app.component(...)`; elk scherm importeert wat het gebruikt.
- **Schermdata tegelijk met schermcode**: start het ophalen van de data (en `/api/user`) op hetzelfde moment
  als het laden van de route-chunk (in de route of een loader), niet pas in `onMounted` na het laden.
  Onafhankelijke verzoeken parallel (`Promise.all`); doel: hoogstens 3 opeenvolgende netwerkrondes.
- **Zware onderdelen** (teksteditor, grafieken, datumkiezers) via `defineAsyncComponent`, alleen op het scherm
  dat ze gebruikt.
- **Kleuren alleen via variabelen uit `huisstijl.css`** (`var(--…)`); nooit een hex- of rgb-waarde in een
  component.
- Budget: eerste lading hoogstens 1,2x het oude scherm, hoofdbundel hoogstens 50 KB gzip. Raakt je wijziging de
  hoofdbundel of het laden, kijk dan met de bundle-visualizer en zet de meting (oud / nieuw vóór / nieuw na,
  desktop en mobiel, eerste lading, F5 en menuklik) in de PR. Niet elk scherm hoeft de volledige meting.

## Tests

5. Unit-tests naast de code in `__tests__/`; e2e voor de kernflow. Voeg het scherm toe aan
   `frontend/e2e/support/screens.ts`: dan krijgt het de layouttest op 1440 en 375 px (overflow, overlap,
   uitlijning via DOM/CSS, geen screenshots) en de axe-check.
6. Laat de subagent `design` de geraakte schermen nalopen.
7. Draai `npm test`, `npm run type-check` en `npm run lint` in `frontend/`.
