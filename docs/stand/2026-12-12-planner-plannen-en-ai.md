# Stand 2026-12-12: Beregeningsplanner, deel 1 (plannen + AI-koppeling)

## Gedaan
- Domein `backend/app/Domains/Planner`: `Plan`, `SprinklerEntry`, `PlanStore` (zien: eigen of `plannen.alle`), `PlannerData` (assortiment + eigen sproeiers voor de kern, 30 s cache), `PlanKernel` (Node-proces met tijdslimiet en twee rekenplekken), `LegacyPlanImport` + `planner:import-oud`.
- Migraties 0570 (`plans`) en 0571 (`sprinkler_library`).
- Rekenkern in `frontend/src/planner/kern` (ongewijzigde JS als ES-modules) + `plan-builder.d.ts`; vitest op de kern.
- MCP: `plan_maken` en `plan_details` uit `ToolRegistry::WAITING`; `plan_omzetten` wacht nog.
- Eerste-start-keten: `planner:import-oud --auto` in `entrypoint.sh` en stap `planner` in `Status\Takeover`.
- Bevroren in `hub/`: de kernbestanden van de planner, `plan-builder.js`, `sprinklers.js`, `mcp-tools-plan.js`.

## Volgt
- Plannerscherm in de SPA (`/app/beregening`), plannenoverzicht, plan-API (opslaan, historie, goedkeuren), Beheer > Sproeiers, tekening indienen zonder account, plan herkennen.
- `plan_omzetten` op de offerte- en werkorderservice (thread Offertes).
