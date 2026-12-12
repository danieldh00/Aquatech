# Stand 2026-12-12: plan-API, Plannenoverzicht en Beheer > Sproeiers (golf 4)

## Wat er staat
- **Plan-API** (`app/Domains/Planner/Http`, routes in `planner-routes.php`, ADR 0076): lijst (eigen of alle, filters status, archief, verwijderd), openen, opslaan, verwijderen, goedkeuring vragen, goedkeuren/intrekken, historie met kopieën, definitief wissen, sproeierbibliotheek lezen/vervangen/terugzetten. Contract gelijk aan de oude app.
- **Historie** (migratie 0572 `plan_history`), samenvatting per plan (`PlanSummary`), bewaren met historie (`PlanStore`), lijsten (`PlanView`).
- **Plannenoverzicht** `/app/plannen` (`PlannenView.vue`): zoeken, filter op gebruiker, status, archief, verwijderde plannen (beheer), KPI's, details met tijdlijn, openen of als kopie openen, goedkeuren, offerte maken (goedgekeurd), definitief wissen, Excel-export.
- **Beheer > Sproeiers** `/app/beheer/sproeiers` (`SproeiersView.vue`): standaard + eigen regels, Excel downloaden (= sjabloon) en inlezen, terug naar standaard.
- **Reviewpunten uit PR 693**: tests op 403 zonder recht en 404 voor een plan van een andere organisatie, test dat terugvragen van `plan_maken` geen planlimiet kost, en `planner:import-oud` met een lock (een tweede opdracht tegelijk slaat over).

## Bevroren
- `hub/frontend/plannen/`, `hub/frontend/beheer/sproeiers.js`, `hub/backend/src/platform/plan-store.js`, `plan-summary.js` erbij in domein `beregeningsplanner`.

## Wat volgt (zelfde golf)
- Plannerscherm `/app/beregening` (oude plannercode als modules), plan herkennen (AI met de eigen sleutel, lokale herkenning, leren), tekening indienen zonder account, planner-catalogus voor de shop, CSP-uitbreiding.
- `plan_omzetten` wacht op de offerte- en werkorderservice (thread Offertes).

## Handwerk voor de eigenaar
- Geen.
