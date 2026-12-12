---
titel: Plannenoverzicht en sproeierbeheer in de nieuwe versie
---

## Nieuws
- [plannen] In de nieuwe versie staan de beregeningsplannen in een eigen overzicht: zoeken, filteren op status, details met de tijdlijn, goedkeuren en exporteren naar Excel.
- [beheer] Beheer > Sproeiers staat in de nieuwe versie: de sproeierbibliotheek als Excel downloaden, aanpassen en weer inlezen.

## Changelog
Nieuwe stack, domein `Planner` (ADR 0076): plan-API met het contract van de oude app (`/api/plans`: lijst, openen, opslaan, verwijderen, goedkeuring vragen, goedkeuren, historie met kopieën, definitief wissen) en `/api/sprinkler-library` (controle met de rekenkern via `PlanKernel::sanitizeLibrary`). Migratie 0572 `plan_history`. SPA-schermen `/app/plannen` en `/app/beheer/sproeiers`; ExcelJS als vendorbestand onder `/app/vendor/` (alleen geladen bij gebruik). `planner:import-oud` met een lock tegen een tweede gelijktijdige run. Geen nieuwe dependencies.
