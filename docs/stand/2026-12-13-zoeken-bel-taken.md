# Stand 2026-12-13: zoeken, bel en Openstaande taken (golf 2 van het ontwerp)

## Wat er staat
- **Zoeken in de zijbalk** (`SidebarSearch.vue`, `GET /api/search?q=`, domein Dashboard `GlobalSearch`): klanten, offertes, werkorders, facturen en artikelen in één keer, per soort alleen met het recht en de module van dat scherm (offertes zonder `offertes.alle` alleen eigen). Vijf per groep, tekst met `%` en `_` letterlijk, minimaal twee tekens, Ctrl+K of `/` focust het veld.
- **Openstaande taken** (`GET /api/tasks`, `OpenTasks`): werkorders in te plannen, nieuwe webshopbestellingen, bestelvoorstellen en artikelen zonder categorie; volgt module `dashboard-taken`, recht en module van de eigen schermen. Blok op het dashboard (`TakenBlok.vue`) en bel met teller in de kopbalk (ververst elke 3 minuten en bij openen).

## Wat nog niet
- Taken: aanbetalingsfacturen versturen en servertaken (komen na de cutover uit `ops/servertaken`).
- Menuregels Mijn portaal, Klantdossiers en Hoofdbeheer.
- Per scherm de vergelijking oud-nieuw (volgende golven).
