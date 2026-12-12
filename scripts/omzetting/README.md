# scripts/omzetting

Hulpscripts voor de omzetting van `hub/` naar de nieuwe stack (`backend/`, `frontend/`, `ops/`).
Scripts in deze map zijn plain Node (ESM, `.mjs`) zonder dependencies en wijzigen niets aan de app.

## inventaris.mjs

Houdt de omzetlijst `docs/omzetting/inventaris.json` gelijk aan de code in `hub/`. Het script leest alle HTTP-routes
(`hub/backend/src/**/*.js`: `<naam>.get|post|put|patch|delete|all|use('/pad', ...)` met een tekstpad of een lijst tekstpaden;
dynamische paden en `.use` zonder pad tellen niet mee) en alle tabellen uit `pgschema.js` (min tabellen die later met `DROP TABLE` verdwijnen).
Het domein volgt uit de map onder `hub/backend/src/` (bestanden in de root zijn `kern`) of, bij tabellen, uit een korte lijst naamregels.

| Modus | Doen |
|---|---|
| `--check` (standaard) | Faalt met exitcode 1 als het bestand afwijkt van de code, en toont wat er is bijgekomen en verdwenen. Dit draait in CI (`nieuw-guards`, job `omzetlijst`). |
| `--update` | Schrijft het bestand opnieuw. Bestaande items houden hun status, nieuwe items worden `open`, verdwenen items vallen weg. |
| `--samenvatting` | Telt per domein en status. |

Status per item: `open` (nog om te zetten), `omgezet` (staat in de nieuwe stack), `vervalt` (gaat bewust niet mee). Een nieuw item
krijgt direct `vervalt` als een besluit in `OUT_OF_SCOPE` (bovenin het script) het uitsluit; daarna wint altijd de status die met de hand is gezet.

Test: `node --test scripts/omzetting/inventaris.test.mjs`.
