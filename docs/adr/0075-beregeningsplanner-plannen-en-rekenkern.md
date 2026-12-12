# ADR 0075: Beregeningsplanner in de nieuwe stack: plannen, rekenkern via Node, AI-koppeling eerst

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0016 (rekenkernen), ADR 0065 (MCP-server)

## Besluit
- **Eén rekenkern, ongewijzigd JavaScript.** De rekenkern van de planner (geometrie, sproeierbibliotheek, catalogus, plaatsing, hydraulica, stuklijst, concept) staat in `frontend/src/planner/kern/`: dezelfde code als `hub/frontend/beregening/js`, alleen omgezet van `window`-script naar ES-module met `install(venster)`. `plan-builder.js` is `hub/backend/src/beregening/plan-builder.js` met dezelfde uitkomst (getest op een vaste tuin). De SPA krijgt vaste typen via `plan-builder.d.ts`; de kern zelf wordt niet herschreven in TypeScript.
  - Reden: de kern is jaren bijgeschaafd (plaatsing, drukverlies, stuklijst). Herschrijven kost veel en geeft kans op andere uitkomsten tussen oud en nieuw. Een getypte gevel geeft de SPA de veiligheid; bestanden kunnen later één voor één naar TypeScript als er reden voor is.
- **Rekenen voor de AI-koppeling in Node naast PHP.** `App\Domains\Planner\PlanKernel` start per berekening `node resources/planner/plan-cli.mjs` met de invoer op stdin (tijdslimiet 20 s, hoogstens 2 tegelijk via cachelocks, 256 MB). Het app-image krijgt `nodejs` uit Alpine (geen npm, geen pakketten) en een kopie van `frontend/src/planner/kern`. Geen tweede service, geen netwerk, geen geheimen naar Node: Laravel geeft het assortiment (artikelcode, naam, verkoopprijs, op voorraad) en de eigen sproeierbibliotheek mee.
  - Afgewezen: de kern in PHP nabouwen (dubbel onderhoud, andere uitkomsten); de Node-winkel als rekenservice (koppelt de app aan de winkelcontainer).
- **Volgorde golf 4:** eerst opslag + `plan_maken` en `plan_details` (Daniël: AI-koppeling belangrijk), daarna het plannerscherm in de SPA, `plan_omzetten` als laatste (bouwt op de offerte- en werkorderservice van de thread Offertes).
- **Plannen** (migratie 0570): `plans` met de tekening als jsonb in `data` en de achtergrondafbeelding apart in `background` (nooit in lijsten of de berekening). Eigenaar = medewerker (`owner_id`) of klant (`customer_id`); een plan van een anonieme tekening heeft geen eigenaar. Zien: eigen plannen, met `plannen.alle` alle plannen (zelfde regel als oud). Een goedgekeurd plan dat via de AI-koppeling wordt bijgewerkt gaat terug naar `ter_controle`.
- **Eigen sproeierbibliotheek** (migratie 0571): `sprinkler_library`, alleen de afwijkingen van de standaard, als jsonb.
- **Overname** met `planner:import-oud --auto` bij de eerste start (stap `planner` in `Status\Takeover`, na de AI-koppelingen): plannen houden hun id (links in oude mails en offertes blijven kloppen); eigenaar = klant op id, medewerker op e-mailadres; een plan van een gast, systeemaccount of uitgeschakeld account komt zonder eigenaar mee; een plan waarvan de medewerker hier nog niet bestaat wacht op een volgende start. De bibliotheek komt alleen mee zolang hij hier leeg is.

## Gevolg
- Het app-image wordt ongeveer 40 MB groter (Node uit Alpine).
- `plan_maken` en `plan_details` werken weer met hetzelfde contract als in de oude app; de link wijst naar `/app/beregening/?plan=<id>`. Tot het plannerscherm in de SPA staat, opent die link de oude planner (zelfde id).
- Niet in deze stap: historie van aanvragen (`history`), plan herkennen (AI-vision en lokale herkenning), tekening indienen zonder account, goedkeuren en het Beheer-scherm Sproeiers. Die komen met het plannerscherm.
