# Stand 2026-12-13: schil en dashboard in het ontwerp van de oude app (golf 1)

## Wat er staat
- **Kopbalk en zijbalk** zoals oud: logo, menuknop op smal scherm, gebruikersmenu (Nieuws, Mijn profiel, Uitloggen) met initialen, nieuwsstip, accordeonmenu met iconen, subkopjes in Beheer, voetlinks, inklappen tot iconen. Component `AppHeader.vue`, iconen in `nav-icons.ts`.
- **Dashboard** (`HomeView.vue`): begroeting, nieuwsmelding, Vandaag-blok (dagnavigatie, Hele ploeg, klussen met status en voortgang), KPI's. Stijl in `views/dashboard/dashboard.css`.
- **Tokens** in `huisstijl.css` naar de waarden van de oude app, behalve waar WCAG AA het niet toelaat (ADR 0125).
- Tests aangepast: menu-, home- en auth-tests volgen de nieuwe opbouw; 373 e2e, 576 unit groen.

## Wat nog niet
- Zoekveld in de zijbalk, bel met teller, blok Openstaande taken en menuregels Mijn portaal, Klantdossiers, Hoofdbeheer (backend nodig).
- Per scherm vergelijking oud-nieuw (de rest van de schermen).
