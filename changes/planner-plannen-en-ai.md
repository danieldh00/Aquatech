---
titel: Beregeningsplannen via de AI-koppeling in de nieuwe stack
---

## Nieuws
- [plannen] In de nieuwe versie maakt de AI-koppeling (bijvoorbeeld Claude) weer een beregeningsplan uit een tekening en vat hij een bestaand plan samen. Bestaande plannen en de eigen sproeiers gaan bij de overstap vanzelf mee.

## Changelog
Nieuwe stack: domein `Planner` (ADR 0075) met `plans` (migratie 0570, achtergrond apart van de tekening) en `sprinkler_library` (0571). De rekenkern van de planner staat ongewijzigd als ES-modules in `frontend/src/planner/kern` (typen in `plan-builder.d.ts`); de backend rekent ermee via `node resources/planner/plan-cli.mjs` (`PlanKernel`: 20 s, 2 tegelijk, 256 MB). MCP-tools `plan_maken` en `plan_details` terug met hetzelfde contract; `plan_omzetten` volgt met de offertes. Overname met `planner:import-oud --auto` (stap `planner` in de eerste-start-keten). App-image krijgt `nodejs` uit Alpine; geen nieuwe npm- of composer-dependencies.
